<?php

namespace App\Services\Execution;

use App\Contracts\Execution\ContextualNodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Exceptions\Execution\RetryableNodeException;
use App\Jobs\RunWorkflowNode;
use App\Models\NodeExecution;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\Automation\Mapping;
use App\Services\Automation\NodeConfiguration;
use App\Services\Billing\BillingUsage;
use App\Services\Workflow\NodeName;
use App\Services\Workflow\WorkflowGraphValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class ExecutionEngine
{
    private const MAX_PAYLOAD_BYTES = 65536;

    private const MAX_INPUT_DEPTH = 100;

    /**
     * Must be longer than the RunWorkflowNode timeout, so a worker has
     * always stopped before its node can be recovered.
     */
    public const LEASE_SECONDS = 100;

    public function __construct(
        private readonly NodeRegistry $registry,
        private readonly DependencyResolver $resolver,
        private readonly WorkflowGraphValidator $validator
    ) {}

    public function start(
        Workflow $workflow,
        User $user,
        array $input,
        string $idempotencyKey,
        string $triggerType = 'manual'
    ): array {
        $this->validateInput($input);

        $requestHash = hash(
            'sha256',
            json_encode(
                $this->canonicalize($input),
                JSON_THROW_ON_ERROR |
                JSON_PRESERVE_ZERO_FRACTION
            )
        );

        return DB::transaction(function () use (
            $workflow,
            $user,
            $input,
            $idempotencyKey,
            $requestHash,
            $triggerType
        ) {
            $locked = Workflow::query()
                ->where('organization_id', $workflow->organization_id)
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = WorkflowExecution::query()
                ->where('organization_id', $locked->organization_id)
                ->where('workflow_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                abort_unless(
                    hash_equals(
                        $existing->request_hash,
                        $requestHash
                    ),
                    409,
                    'Idempotency key already used with different input.'
                );

                abort_if(
                    $existing->trigger_type !== $triggerType,
                    409,
                    'Idempotency key belongs to a different trigger type.'
                );

                return [
                    'execution' => $existing,
                    'replayed' => true,
                ];
            }

            abort_if(
                $locked->status === 'archived',
                404
            );

            if (! $locked->published_version_id) {
                throw ValidationException::withMessages([
                    'workflow' => [
                        'Publish the workflow before executing it.',
                    ],
                ]);
            }

            $version = $locked->versions()
                ->whereKey($locked->published_version_id)
                ->firstOrFail();

            $definition = $version->definition;

            $this->validator->validateForPublishing(
                $definition
            );

            $this->registry->validateExecutable(
                $definition,
                $locked->organization_id
            );

            abort_unless(
                NodeConfiguration::triggerMode($definition) === $triggerType,
                409,
                'Workflow trigger type does not match its published definition.'
            );

            // Counts once per run, whatever started it. A 402 or 429 when the
            // plan doesn't allow another one.
            app(BillingUsage::class)->reserveExecution(
                (string) $locked->organization_id
            );

            $execution = WorkflowExecution::create([
                'organization_id' => $locked->organization_id,
                'workflow_id' => $locked->id,
                'workflow_version_id' => $version->id,
                'version_number' => $version->version,
                'created_by' => $user->id,
                'trigger_type' => $triggerType,
                'status' => 'queued',
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'input_data' => $input,
            ]);

            foreach ($definition['nodes'] as $node) {
                $execution->nodes()->create([
                    'node_key' => $node['id'],
                    'node_type' => $node['type'],
                    'status' => 'pending',
                    'attempts' => 0,
                    'max_attempts' => 3,
                ]);
            }

            $this->advanceLocked($execution);

            return [
                'execution' => $execution,
                'replayed' => false,
            ];

        }, 3);
    }

    private function validateInput(array $input): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages([
            'input' => [$message],
        ]);

        try {
            json_encode(
                $input,
                JSON_THROW_ON_ERROR,
                self::MAX_INPUT_DEPTH
            );
        } catch (JsonException) {
            $fail(
                'Input must be valid JSON, at most '.
                self::MAX_INPUT_DEPTH.' levels deep.'
            );
        }

        if (! $this->withinPayloadLimit($input)) {
            $fail('Input exceeds 64 KiB.');
        }

        // PostgreSQL cannot store this character in a JSON column.
        if ($this->containsNullCharacter($input)) {
            $fail('Input contains a null character, which is not allowed.');
        }
    }

    private function containsNullCharacter(mixed $value): bool
    {
        if (is_string($value)) {
            return str_contains($value, "\0");
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $key => $item) {
            if (
                $this->containsNullCharacter($key) ||
                $this->containsNullCharacter($item)
            ) {
                return true;
            }
        }

        return false;
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as &$item) {
            $item = $this->canonicalize($item);
        }

        return $value;
    }

    private function withinPayloadLimit(
        mixed $value
    ): bool {
        return strlen(
            json_encode(
                $value,
                JSON_THROW_ON_ERROR
            )
        ) <= self::MAX_PAYLOAD_BYTES;
    }

    private function advanceLocked(
        WorkflowExecution $execution
    ): void {
        if ($execution->isTerminal()) {
            return;
        }

        $definition = $execution
            ->publishedVersion
            ->definition;

        $nodes = $execution->nodes()
            ->get()
            ->keyBy('node_key');

        $ready = [];

        do {
            $changed = false;

            foreach ($definition['nodes'] as $specification) {
                $node = $nodes->get(
                    $specification['id']
                );

                if ($node->status !== 'pending') {
                    continue;
                }

                $incoming = $this->resolver
                    ->incomingEdges(
                        $definition,
                        $node->node_key
                    );

                if ($node->node_type === 'trigger') {
                    $node->update([
                        'status' => 'ready',
                        'available_at' => now(),
                    ]);

                    $ready[] = $node->id;
                    $changed = true;

                    continue;
                }

                if (! $this->resolver->dependenciesSettled(
                    $incoming,
                    $nodes
                )) {
                    continue;
                }

                $activeParents = $this->resolver
                    ->activeParentOutputs(
                        $incoming,
                        $nodes
                    );

                if (count($activeParents) === 0) {
                    $node->update([
                        'status' => 'skipped',
                        'finished_at' => now(),
                    ]);

                } else {
                    $availableAt = now();

                    if ($node->node_type === 'delay') {
                        $seconds = NodeConfiguration::delaySeconds(
                            $specification['data'] ?? []
                        );

                        $availableAt = now()->addSeconds($seconds);
                    }

                    $node->update([
                        'status' => 'ready',
                        'available_at' => $availableAt,
                    ]);

                    // workflow:dispatch queues a delay when it is due.
                    if ($node->node_type !== 'delay') {
                        $ready[] = $node->id;
                    }
                }

                $changed = true;
            }

        } while ($changed);

        DB::afterCommit(fn () => $this->dispatchNodes($ready));

        $completed = $nodes->every(
            fn (NodeExecution $node) => in_array(
                $node->status,
                ['succeeded', 'skipped'],
                true
            )
        );

        if (! $completed) {
            return;
        }

        $outputNodes = $nodes
            ->filter(
                fn (NodeExecution $node) => $node->node_type === 'output' &&
                    $node->status === 'succeeded'
            )
            ->pluck('node_key')
            ->values()
            ->all();

        $execution->update([
            'status' => 'succeeded',

            'output_data' => [
                'output_node_ids' => $outputNodes,
            ],

            'finished_at' => now(),
        ]);
    }

    /**
     * Queue nodes straight away. If this fails, the scheduled
     * workflow:dispatch command picks them up instead.
     */
    private function dispatchNodes(array $nodeIds): void
    {
        foreach ($nodeIds as $nodeId) {
            try {
                RunWorkflowNode::dispatch($nodeId);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function claim(string $nodeId): ?array
    {
        $executionId = NodeExecution::query()
            ->whereKey($nodeId)
            ->value('execution_id');

        if (! $executionId) {
            return null;
        }

        return DB::transaction(function () use (
            $nodeId,
            $executionId
        ) {
            $execution = WorkflowExecution::query()
                ->whereKey($executionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($execution->isTerminal()) {
                return null;
            }

            $node = $execution->nodes()
                ->whereKey($nodeId)
                ->firstOrFail();

            if ($node->status === 'running') {
                if (
                    $node->lease_expires_at &&
                    $node->lease_expires_at->isPast()
                ) {
                    // Nobody knows if the node finished, so only
                    // repeat it when that cannot do any harm.
                    $safe = $this->registry->safeToRepeat(
                        $node->node_type
                    );

                    $this->retryOrFailLocked(
                        $execution,
                        $node,
                        $safe
                            ? 'The worker stopped before this node finished.'
                            : 'The worker stopped before this node finished. Its action may already have happened, so it was not repeated.',
                        $safe
                    );
                }

                return null;
            }

            if (! in_array(
                $node->status,
                ['ready', 'retry_wait'],
                true
            )) {
                return null;
            }

            if (
                $node->available_at &&
                $node->available_at->isFuture()
            ) {
                return null;
            }

            $definition = $execution
                ->publishedVersion
                ->definition;

            $specification = collect(
                $definition['nodes']
            )->firstWhere(
                'id',
                $node->node_key
            );

            $nodes = $execution->nodes()
                ->get()
                ->keyBy('node_key');

            $input = $this->resolver->resolveInput(
                $execution,
                $definition,
                $node->node_key,
                $nodes,
                forceMap: $node->node_type === 'merge'
            );

            if (! $this->withinPayloadLimit($input)) {
                $this->retryOrFailLocked(
                    $execution,
                    $node,
                    'Node input exceeds 64 KiB.',
                    false
                );

                return null;
            }

            $token = (string) Str::uuid();

            $node->update([
                'status' => 'running',
                'attempts' => $node->attempts + 1,

                'input_data' => [
                    'value' => $input,
                ],

                'lease_token' => $token,

                'lease_expires_at' => now()->addSeconds(
                    self::LEASE_SECONDS
                ),

                'started_at' => $node->started_at ?? now(),

                'available_at' => null,
            ]);

            $execution->update([
                'status' => 'running',

                'started_at' => $execution->started_at ?? now(),
            ]);

            return [
                'execution_id' => $execution->id,
                'node_id' => $node->id,
                'token' => $token,
                'specification' => $specification,
                'input' => $input,
            ];

        }, 3);
    }

    public function executeNode(string $nodeId): void
    {
        $claim = $this->claim($nodeId);

        if (! $claim) {
            return;
        }

        $node = $claim['specification'];

        try {
            $runner = $this->registry->resolve($node['type']);

            $input = Mapping::apply(
                $claim['input'],
                $node['data']['input_mapping'] ?? null
            );

            // Mapping can copy a large field more than once.
            if (! $this->withinPayloadLimit($input)) {
                throw new NodeFailedException(
                    'Mapped node input exceeds 64 KiB.'
                );
            }

            if ($runner instanceof ContextualNodeRunnerInterface) {
                $result = $runner->executeWithContext(
                    $node,
                    $input,
                    new ExecutionContext(
                        executionId: $claim['execution_id'],
                        nodeExecutionId: $claim['node_id'],
                        leaseToken: $claim['token']
                    )
                );
            } else {
                $result = $runner->execute(
                    $node,
                    $input,
                    $claim['node_id']
                );
            }

            $result = new NodeResult(
                Mapping::apply(
                    $result->value,
                    $node['data']['output_mapping'] ?? null
                ),
                $result->branch
            );

            if (! $this->withinPayloadLimit($result->value)) {
                throw new NodeFailedException(
                    'Node output exceeds 64 KiB.'
                );
            }

            if ($this->containsNullCharacter($result->value)) {
                throw new NodeFailedException(
                    'Node output contains a null character, which is not allowed.'
                );
            }

        } catch (RetryableNodeException $exception) {
            $this->completeFailure(
                $claim,
                $exception->getMessage(),
                true,
                $exception->retryAfter ?? 0,
                $exception->countsAsAttempt
            );

            return;

        } catch (NodeFailedException $exception) {
            $this->completeFailure(
                $claim,
                $exception->getMessage(),
                false
            );

            return;

        } catch (Throwable $exception) {
            Log::warning('Workflow node failed', [
                'node_id' => $nodeId,
                'exception_type' => get_class($exception),
            ]);

            $this->completeFailure(
                $claim,
                'Node execution failed.',
                false
            );

            return;
        }

        $this->completeSuccess(
            $claim,
            $result
        );
    }

    /**
     * The token changes when the node is recovered, so a late result is
     * still accepted if nobody has recovered the node yet. Dropping it
     * would repeat work that is known to be done.
     */
    private function ownsLease(
        NodeExecution $node,
        string $token
    ): bool {
        return $node->status === 'running' &&
            $node->lease_token === $token;
    }

    private function completeSuccess(
        array $claim,
        NodeResult $result
    ): void {
        DB::transaction(function () use ($claim, $result) {
            $execution = WorkflowExecution::query()
                ->whereKey($claim['execution_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($execution->isTerminal()) {
                return;
            }

            $node = $execution->nodes()
                ->whereKey($claim['node_id'])
                ->firstOrFail();

            if (! $this->ownsLease($node, $claim['token'])) {
                return;
            }

            $node->update([
                'status' => 'succeeded',

                'output_data' => [
                    'value' => $result->value,
                ],

                'branch' => $result->branch,

                'error_message' => null,

                'lease_token' => null,

                'lease_expires_at' => null,

                'finished_at' => now(),
            ]);

            $this->advanceLocked($execution);

        }, 3);
    }

    private function completeFailure(
        array $claim,
        string $message,
        bool $retryable,
        int $retryAfter = 0,
        bool $countsAsAttempt = true
    ): void {
        DB::transaction(function () use (
            $claim,
            $message,
            $retryable,
            $retryAfter,
            $countsAsAttempt
        ) {
            $execution = WorkflowExecution::query()
                ->whereKey($claim['execution_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($execution->isTerminal()) {
                return;
            }

            $node = $execution->nodes()
                ->whereKey($claim['node_id'])
                ->firstOrFail();

            if (! $this->ownsLease($node, $claim['token'])) {
                return;
            }

            if (! $countsAsAttempt) {
                $node->attempts = max(0, $node->attempts - 1);
            }

            $this->retryOrFailLocked(
                $execution,
                $node,
                $message,
                $retryable,
                $retryAfter
            );

        }, 3);
    }

    private function retryOrFailLocked(
        WorkflowExecution $execution,
        NodeExecution $node,
        string $message,
        bool $retryable,
        int $retryAfter = 0
    ): void {
        if (
            $retryable &&
            $node->attempts < $node->max_attempts
        ) {
            $delay = max(
                $retryAfter,
                min(
                    60,
                    5 * (2 ** max(0, $node->attempts - 1))
                )
            );

            $node->update([
                'status' => 'retry_wait',

                'error_message' => $message,

                'available_at' => now()->addSeconds($delay),

                'lease_token' => null,

                'lease_expires_at' => null,
            ]);

            return;
        }

        $node->update([
            'status' => 'failed',

            'error_message' => $message,

            'lease_token' => null,

            'lease_expires_at' => null,

            'available_at' => null,

            'finished_at' => now(),
        ]);

        $specification = collect(
            $execution->publishedVersion->definition['nodes']
        )->firstWhere('id', $node->node_key);

        $name = NodeName::for($specification);

        $execution->update([
            'status' => 'failed',

            'error_message' => "\"{$name}\": {$message}",

            'finished_at' => now(),
        ]);

        $this->stopRemainingNodes($execution);
    }

    private function stopRemainingNodes(
        WorkflowExecution $execution
    ): void {
        // A running node can't be interrupted. Say so when that matters.
        $execution->nodes()
            ->where('status', 'running')
            ->get()
            ->reject(
                fn (NodeExecution $node) => $this->registry->safeToRepeat($node->node_type)
            )
            ->each(
                fn (NodeExecution $node) => $node->update([
                    'error_message' => 'Stopped while running. Its action may already have happened.',
                ])
            );

        $execution->nodes()
            ->whereIn(
                'status',
                NodeExecution::ACTIVE
            )
            ->update([
                'status' => 'cancelled',

                'lease_token' => null,

                'lease_expires_at' => null,

                'available_at' => null,

                'finished_at' => now(),

                'updated_at' => now(),
            ]);
    }

    public function cancel(
        WorkflowExecution $execution
    ): WorkflowExecution {
        return DB::transaction(function () use ($execution) {
            $locked = WorkflowExecution::query()
                ->where(
                    'organization_id',
                    $execution->organization_id
                )
                ->whereKey($execution->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isTerminal()) {
                return $locked;
            }

            $locked->update([
                'status' => 'cancelled',
                'finished_at' => now(),
            ]);

            $this->stopRemainingNodes($locked);

            return $locked;

        }, 3);
    }
}
