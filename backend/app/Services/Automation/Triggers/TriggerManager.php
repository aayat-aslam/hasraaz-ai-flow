<?php

namespace App\Services\Automation\Triggers;

use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowTrigger;
use App\Services\Automation\NodeConfiguration;
use App\Services\Execution\ExecutionEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TriggerManager
{
    public function __construct(
        private readonly ExecutionEngine $engine,
        private readonly CronSchedule $cron,
        private readonly WebhookSignature $signature
    ) {}

    public function configure(
        Workflow $workflow,
        User $actor,
        string $kind,
        ?string $expression = null
    ): array {
        abort_unless(
            in_array($kind, ['webhook', 'schedule'], true),
            422
        );

        return DB::transaction(function () use (
            $workflow,
            $actor,
            $kind,
            $expression
        ) {

            $locked = Workflow::query()
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $actor->hasPermission(
                    'workflows.update',
                    $locked->organization_id
                )
                && $actor->hasPermission(
                    'workflows.execute',
                    $locked->organization_id
                ),
                403
            );

            $version = $locked->publishedVersion;

            abort_if(
                $locked->status === 'archived' || ! $version,
                409,
                'An active published workflow is required.'
            );

            abort_unless(
                NodeConfiguration::triggerMode(
                    $version->definition
                ) === $kind,
                422,
                'Published workflow uses a different trigger.'
            );

            $nextRun = $kind === 'schedule'
                ? $this->cron->next(
                    $expression ?? '',
                    now()->toImmutable()
                )
                : null;

            $secret = $kind === 'webhook'
                ? bin2hex(random_bytes(32))
                : null;

            $trigger = WorkflowTrigger::query()
                ->where('workflow_id', $locked->id)
                ->lockForUpdate()
                ->first();

            $trigger ??= new WorkflowTrigger([
                'workflow_id' => $locked->id,
            ]);

            $trigger->fill([

                'version_id' => $version->id,

                'actor_id' => $actor->id,

                'kind' => $kind,

                'enabled' => true,

                'secret' => $secret,

                'cron_expression' => $kind === 'schedule'
                        ? $expression
                        : null,

                'next_run_at' => $nextRun,

                'last_error' => null,
            ]);

            $trigger->save();

            return [
                'trigger' => $trigger,
                'secret' => $secret,
            ];
        });
    }

    public function disable(
        Workflow $workflow,
        User $actor
    ): void {
        DB::transaction(function () use (
            $workflow,
            $actor
        ) {

            $locked = Workflow::query()
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $actor->hasPermission(
                    'workflows.update',
                    $locked->organization_id
                ),
                403
            );

            $trigger = WorkflowTrigger::query()
                ->where('workflow_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($trigger) {

                $trigger->update([

                    'enabled' => false,

                    'secret' => null,

                    'next_run_at' => null,
                ]);
            }
        });
    }

    public function receiveWebhook(
        string $triggerId,
        string $timestamp,
        string $eventId,
        string $signature,
        string $rawBody
    ): array {
        abort_if(
            strlen($rawBody) >
            config('automation.max_webhook_bytes'),
            413
        );

        return DB::transaction(function () use (
            $triggerId,
            $timestamp,
            $eventId,
            $signature,
            $rawBody
        ) {

            [$workflow, $trigger] =
                $this->lockPair($triggerId);

            abort_unless(
                $trigger->kind === 'webhook'
                && $trigger->enabled
                && $trigger->secret,
                404
            );

            abort_unless(
                $this->signature->verify(
                    $trigger->secret,
                    $timestamp,
                    $eventId,
                    $signature,
                    $rawBody
                ),
                401,
                'Invalid webhook signature.'
            );

            $actor = $this->authorizedActor(
                $workflow,
                $trigger
            );

            abort_unless(
                $actor,
                409,
                'Webhook trigger requires reconfiguration.'
            );

            try {

                $input = json_decode(
                    $rawBody,
                    true,
                    32,
                    JSON_THROW_ON_ERROR
                );

            } catch (JsonException) {

                abort(422, 'Invalid JSON payload.');
            }

            abort_unless(
                is_array($input),
                422,
                'Webhook payload must be a JSON object or array.'
            );

            $key = Uuid::uuid5(
                Uuid::NAMESPACE_URL,
                'hasraaz:webhook:'
                .$trigger->id
                .':'
                .strtolower($eventId)
            )->toString();

            $result = $this->engine->start(

                $workflow,

                $actor,

                $input,

                $key,

                'webhook'
            );

            if (! $result['replayed']) {

                $trigger->update([
                    'last_run_at' => now(),
                ]);
            }

            return $result;
        });
    }

    public function runDue(string $triggerId): bool
    {
        return DB::transaction(function () use ($triggerId) {

            [$workflow, $trigger] =
                $this->lockPair($triggerId);

            if (
                ! $trigger->enabled
                || $trigger->kind !== 'schedule'
                || ! $trigger->next_run_at
                || $trigger->next_run_at->isFuture()
            ) {
                return false;
            }

            $actor = $this->authorizedActor(
                $workflow,
                $trigger
            );

            if (! $actor) {

                $trigger->update([
                    'enabled' => false,
                    'next_run_at' => null,
                    'last_error' => 'trigger_requires_reconfiguration',
                ]);

                return false;
            }

            $scheduledAt = $trigger->next_run_at
                ->utc()
                ->toIso8601String();

            $key = Uuid::uuid5(
                Uuid::NAMESPACE_URL,
                'hasraaz:schedule:'
                .$trigger->id
                .':'
                .$scheduledAt
            )->toString();

            try {

                // Skip missed intervals instead of creating
                // an unlimited backlog after downtime.
                $nextRun = $this->cron->next(
                    $trigger->cron_expression,
                    now()->toImmutable()
                );

                $this->engine->start(

                    $workflow,

                    $actor,

                    [
                        'scheduled_at' => $scheduledAt,
                    ],

                    $key,

                    'schedule'
                );

            } catch (ValidationException) {

                $trigger->update([
                    'enabled' => false,
                    'next_run_at' => null,
                    'last_error' => 'invalid_workflow_configuration',
                ]);

                return false;

            } catch (HttpExceptionInterface $exception) {

                // The workflow is fine, but the plan doesn't allow this run.
                // It is left out, and the trigger goes on with the next one.
                $refused = match ($exception->getStatusCode()) {
                    402 => 'subscription_required',
                    429 => 'execution_limit_reached',
                    default => null,
                };

                if ($refused) {
                    $trigger->update([
                        'next_run_at' => $nextRun,
                        'last_error' => $refused,
                    ]);

                    return false;
                }

                if (! in_array(
                    $exception->getStatusCode(),
                    [403, 404, 409, 422],
                    true
                )) {
                    throw $exception;
                }

                $trigger->update([
                    'enabled' => false,
                    'next_run_at' => null,
                    'last_error' => 'workflow_not_executable',
                ]);

                return false;
            }

            $trigger->update([

                'last_run_at' => now(),

                'next_run_at' => $nextRun,

                'last_error' => null,
            ]);

            return true;
        });
    }

    private function lockPair(string $triggerId): array
    {
        $candidate = WorkflowTrigger::query()
            ->whereKey($triggerId)
            ->firstOrFail();

        // Lock order must remain consistent:
        // workflow first, trigger second.

        $workflow = Workflow::query()
            ->whereKey($candidate->workflow_id)
            ->lockForUpdate()
            ->firstOrFail();

        $trigger = WorkflowTrigger::query()
            ->where('workflow_id', $workflow->id)
            ->whereKey($triggerId)
            ->lockForUpdate()
            ->firstOrFail();

        return [
            $workflow,
            $trigger,
        ];
    }

    private function authorizedActor(
        Workflow $workflow,
        WorkflowTrigger $trigger
    ): ?User {
        if (
            $workflow->status === 'archived'
            || $workflow->published_version_id !== $trigger->version_id
        ) {
            return null;
        }

        $version = $workflow->publishedVersion;

        if (
            ! $version
            || NodeConfiguration::triggerMode(
                $version->definition
            ) !== $trigger->kind
        ) {
            return null;
        }

        $actor = User::query()->find(
            $trigger->actor_id
        );

        if (
            ! $actor
            || ! $actor->hasPermission(
                'workflows.execute',
                $workflow->organization_id
            )
        ) {
            return null;
        }

        return $actor;
    }
}
