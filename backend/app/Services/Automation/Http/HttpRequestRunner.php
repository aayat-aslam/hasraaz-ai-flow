<?php

namespace App\Services\Automation\Http;

use App\Contracts\Execution\ContextualNodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Models\HttpNodeCall;
use App\Models\NodeExecution;
use App\Models\WorkflowExecution;
use App\Services\Automation\NodeConfiguration;
use App\Services\Execution\ExecutionContext;
use App\Services\Execution\NodeResult;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class HttpRequestRunner implements ContextualNodeRunnerInterface
{
    public function __construct(
        private readonly HttpTransport $transport
    ) {
    }

    public function executeWithContext(
        array $node,
        mixed $input,
        ExecutionContext $context
    ): NodeResult {
        $configuration = NodeConfiguration::http(
            $node['data'] ?? []
        );

        $reservation = DB::transaction(function () use (
            $configuration,
            $context
        ) {

            $execution = WorkflowExecution::query()
                ->whereKey($context->executionId)
                ->lockForUpdate()
                ->firstOrFail();

            $nodeExecution = NodeExecution::query()
                ->where('execution_id', $execution->id)
                ->whereKey($context->nodeExecutionId)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $execution->isTerminal()
                || $nodeExecution->node_type !== 'http'
                || $nodeExecution->status !== 'running'
                || $nodeExecution->lease_token !== $context->leaseToken
                || !$nodeExecution->lease_expires_at?->isFuture()
            ) {
                throw new RuntimeException(
                    'HTTP execution lease is no longer valid.'
                );
            }

            $existing = HttpNodeCall::query()
                ->where(
                    'node_execution_id',
                    $nodeExecution->id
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
                        'error_code' => 'previous_outcome_unknown',
                        'finished_at' => now(),
                    ]);
                }

                return [
                    'action' => 'blocked',
                    'call' => $existing,
                ];
            }

            $call = HttpNodeCall::create([

                'organization_id' =>
                    $execution->organization_id,

                'execution_id' => $execution->id,

                'node_execution_id' => $nodeExecution->id,

                'method' => $configuration['method'],

                'destination_host' => $configuration['host'],

                'status' => 'started',
            ]);

            return [
                'action' => 'send',
                'call' => $call,
            ];
        });

        $call = $reservation['call'];

        if ($reservation['action'] === 'replay') {

            return new NodeResult(
                $call->result_payload
            );
        }

        if ($reservation['action'] === 'blocked') {

            throw new NodeFailedException(
                'Previous external request cannot safely be repeated.'
            );
        }

        try {

            // Stable for the lifetime of this logical node.
            $result = $this->transport->send(
                $configuration,
                $input,
                $context->nodeExecutionId
            );

        } catch (NodeFailedException $exception) {

            // Nothing was sent.
            $this->finish($call->id, [

                'status' => 'failed',

                'error_code' => 'request_not_sent',

                'finished_at' => now(),
            ]);

            throw $exception;

        } catch (Throwable $exception) {

            $this->finish($call->id, [

                'status' => 'unknown',

                'error_code' => 'external_outcome_unknown',

                'finished_at' => now(),
            ]);

            throw new NodeFailedException(
                'External HTTP request outcome is unknown.'
            );
        }

        $status = $result['status'];

        if ($status < 200 || $status >= 300) {

            $this->finish($call->id, [

                'status' => 'failed',

                'response_status' => $status,

                'error_code' => 'external_http_error',

                'finished_at' => now(),
            ]);

            throw new NodeFailedException(
                "External HTTP request returned status {$status}."
            );
        }

        $saved = $this->finish($call->id, [

            'status' => 'completed',

            'response_status' => $status,

            'result_payload' => $result,

            'finished_at' => now(),
        ]);

        if (!$saved) {

            throw new NodeFailedException(
                'External result could not be safely finalized.'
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

    private function finish(
        string $id,
        array $attributes
    ): bool {
        return DB::transaction(function () use (
            $id,
            $attributes
        ) {

            $call = HttpNodeCall::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($call->status !== 'started') {
                return false;
            }

            // Use the model to preserve encrypted attribute casting.
            $call->fill($attributes);

            return $call->save();
        });
    }
}
