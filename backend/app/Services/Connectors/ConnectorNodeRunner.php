<?php

namespace App\Services\Connectors;

use App\Contracts\Execution\ContextualNodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Models\ConnectorCall;
use App\Models\IntegrationConnection;
use App\Models\NodeExecution;
use App\Models\WorkflowExecution;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Execution\ExecutionContext;
use App\Services\Execution\NodeResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ConnectorNodeRunner implements ContextualNodeRunnerInterface
{
    public function __construct(

        private readonly ConnectionService $connections,

        private readonly ConnectorTransport $transport,

    ) {
    }

    public function executeWithContext(
        array $node,
        mixed $input,
        ExecutionContext $context
    ): NodeResult {
        $initial = $this->reserveOrReplay(
            $context
        );

        if ($initial['action'] === 'replay') {

            return new NodeResult(
                $initial['call']->result_payload
            );
        }

        if ($initial['action'] === 'blocked') {

            throw new NodeFailedException(
                'Previous connector call cannot be safely repeated.'
            );
        }

        $organizationId =
            $initial['organization_id'];

        try {

            $configuration =
                ConnectorConfiguration::resolve(
                    $node,
                    $organizationId
                );

            $action = $configuration['action'];

            $connection = $this->connections->ready(

                $configuration['connection_id'],

                $organizationId
            );

            // Prepare and validate before reserving the mutation.
            $request = $action->prepare(

                $connection,

                $configuration['parameters'],

                $input
            );

        } catch (ValidationException $exception) {

            throw new NodeFailedException(
                $exception->validator->errors()->first()
            );
        }

        $service = config(
            "connectors.providers.{$connection->provider}.name"
        );

        $reservation = $this->reserveOrReplay(

            $context,

            $connection,

            $action->key()
        );

        if ($reservation['action'] === 'replay') {

            return new NodeResult(
                $reservation['call']->result_payload
            );
        }

        if ($reservation['action'] !== 'send') {

            throw new NodeFailedException(
                'Connector request is not eligible.'
            );
        }

        $call = $reservation['call'];

        try {

            $response = $this->transport->send(
                $request
            );

        } catch (NodeFailedException $exception) {

            // Refused before anything was sent.
            $this->finish(
                $call->id,
                [
                    'status' => 'failed',

                    'error_code' =>
                        'connector_request_not_sent',

                    'finished_at' => now(),
                ]
            );

            throw $exception;

        } catch (Throwable) {

            $this->finish(
                $call->id,
                [
                    'status' => 'unknown',

                    'error_code' =>
                        'external_outcome_unknown',

                    'finished_at' => now(),
                ]
            );

            throw new NodeFailedException(
                "{$service} did not confirm the request, so it may or may not have gone through."
            );
        }

        if (!$response->successful()) {

            $this->finish(
                $call->id,
                [

                    'status' =>
                        $response->status >= 500
                            ? 'unknown'
                            : 'failed',

                    'response_status' =>
                        $response->status,

                    'error_code' =>
                        'external_connector_error',

                    'finished_at' => now(),
                ]
            );

            throw new NodeFailedException(
                "{$service} returned status {$response->status}."
            );
        }

        try {

            $result = $action->normalize(
                $response
            );

            if (
                strlen(json_encode(
                    $result,
                    JSON_THROW_ON_ERROR
                )) > 60000
            ) {
                throw new NodeFailedException(
                    'Connector result is too large.'
                );
            }

        } catch (NodeFailedException $exception) {

            // The service clearly refused the request.
            $this->finish(
                $call->id,
                [

                    'status' => 'failed',

                    'response_status' =>
                        $response->status,

                    'error_code' =>
                        'external_connector_error',

                    'finished_at' => now(),
                ]
            );

            throw $exception;

        } catch (Throwable) {

            $this->finish(
                $call->id,
                [

                    'status' => 'unknown',

                    'response_status' =>
                        $response->status,

                    'error_code' =>
                        'external_confirmation_invalid',

                    'finished_at' => now(),
                ]
            );

            throw new NodeFailedException(
                "{$service} sent an answer that could not be confirmed."
            );
        }

        if (!$this->finish(
            $call->id,
            [

                'status' => 'completed',

                'response_status' =>
                    $response->status,

                'result_payload' => $result,

                'finished_at' => now(),
            ]
        )) {
            throw new NodeFailedException(
                'Connector result could not be finalized.'
            );
        }

        return new NodeResult($result);
    }

    /**
     * A request may have reached the other service before the worker died.
     */
    public function safeToRepeat(): bool
    {
        return false;
    }

    private function reserveOrReplay(
        ExecutionContext $context,
        ?IntegrationConnection $connection = null,
        ?string $action = null
    ): array {
        return DB::transaction(function () use (
            $context,
            $connection,
            $action
        ) {

            $execution = WorkflowExecution::query()

                ->whereKey($context->executionId)

                ->lockForUpdate()

                ->firstOrFail();

            $node = NodeExecution::query()

                ->where(
                    'execution_id',
                    $execution->id
                )

                ->whereKey(
                    $context->nodeExecutionId
                )

                ->lockForUpdate()

                ->firstOrFail();

            if (
                $execution->isTerminal()
                || $node->node_type !== 'connector'
                || $node->status !== 'running'
                || $node->lease_token !==
                $context->leaseToken
                || !$node->lease_expires_at?->isFuture()
            ) {
                throw new RuntimeException(
                    'Connector execution lease is invalid.'
                );
            }

            $existing = ConnectorCall::query()

                ->where(
                    'node_execution_id',
                    $node->id
                )

                ->lockForUpdate()

                ->first();

            if ($existing) {

                if ($existing->status === 'completed') {

                    return [
                        'action' => 'replay',

                        'call' => $existing,
                    ];
                }

                if ($existing->status === 'started') {

                    $existing->update([

                        'status' => 'unknown',

                        'error_code' =>
                            'previous_outcome_unknown',

                        'finished_at' => now(),
                    ]);
                }

                return [
                    'action' => 'blocked',

                    'call' => $existing,
                ];
            }

            if (!$connection) {

                return [

                    'action' => 'prepare',

                    'organization_id' =>
                        $execution->organization_id,
                ];
            }

            $currentConnection =
                IntegrationConnection::query()

                    ->where(
                        'organization_id',
                        $execution->organization_id
                    )

                    ->whereKey($connection->id)

                    ->lockForUpdate()

                    ->firstOrFail();

            if (
                $currentConnection->status !== 'active'
                || $currentConnection->credential_version !==
                $connection->credential_version
            ) {
                throw new NodeFailedException(
                    'Connector credential changed during preparation.'
                );
            }

            $call = ConnectorCall::create([

                'organization_id' =>
                    $execution->organization_id,

                'connection_id' =>
                    $connection->id,

                'execution_id' =>
                    $execution->id,

                'node_execution_id' =>
                    $node->id,

                'provider' =>
                    $connection->provider,

                'action' => $action,

                'status' => 'started',
            ]);

            return [

                'action' => 'send',

                'call' => $call,
            ];
        });
    }

    private function finish(
        string $id,
        array $attributes
    ): bool {
        return DB::transaction(function () use (
            $id,
            $attributes
        ) {

            $call = ConnectorCall::query()

                ->whereKey($id)

                ->lockForUpdate()

                ->firstOrFail();

            if ($call->status !== 'started') {

                return false;
            }

            $call->fill($attributes);

            return $call->save();
        });
    }
}
