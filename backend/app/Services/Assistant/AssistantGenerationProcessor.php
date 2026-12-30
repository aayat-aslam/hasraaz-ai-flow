<?php

namespace App\Services\Assistant;

use App\Contracts\Assistant\AssistantProvider;
use App\Exceptions\AI\ProviderRequestException;
use App\Models\AiCredential;
use App\Models\User;
use App\Services\Billing\BillingMoney;
use App\Services\Billing\BillingUsage;
use App\Services\Templates\CanonicalJson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class AssistantGenerationProcessor
{
    public function __construct(
        private AssistantProvider $provider,

        private AssistantAccess $access,

        private AssistantGraphSchema $schema,

        private AssistantGraphBuilder $builder,

        private AssistantRateLimiter $rateLimiter,

        private BillingUsage $billing,
    ) {}

    public function process(string $id): void
    {
        try {
            $claim = $this->claim($id);
        } catch (
            HttpExceptionInterface|
            ValidationException $exception
        ) {
            DB::table('assistant_generations')
                ->where('id', $id)
                ->where('status', 'queued')
                ->update([
                    'status' => 'failed',

                    'error_code' => 'PRE_SUBMISSION_REJECTED',

                    'finished_at' => now(),

                    'updated_at' => now(),
                ]);

            return;
        }

        if (! $claim) {
            return;
        }

        $started = hrtime(true);

        try {
            $response = $this->provider->generate(
                $claim['row']->provider,

                $claim['row']->model,

                $claim['api_key'],

                $claim['payload']['system_instructions'],

                $claim['payload']['input'],

                $claim['max_output_tokens'],

                $claim['schema'],

                $claim['location']
            );
        } catch (Throwable $exception) {
            // Refused, so surely nothing was used. The reservation is
            // released.
            if (
                $exception instanceof ProviderRequestException
                && $exception->outcome === 'rejected'
            ) {
                $this->finish(
                    $claim,
                    'failed',
                    null,
                    ['input_tokens' => 0, 'output_tokens' => 0],
                    strtoupper($exception->errorCode),
                    $started
                );

                return;
            }

            // A timeout or transport failure may mean
            // that the provider processed the request.
            $this->finish(
                $claim,

                'unknown',

                null,

                null,

                'PROVIDER_OUTCOME_UNKNOWN',

                $started
            );

            Log::warning(
                'Assistant provider outcome unknown.',
                [
                    'generation_id' => $id,

                    'exception_type' => $exception::class,
                ]
            );

            return;
        }

        $result = null;

        $status = 'completed';

        $error = null;

        try {
            if (
                ! ($response['complete'] ?? false)
            ) {
                throw ValidationException::withMessages([
                    'response' => [
                        'Provider response incomplete.',
                    ],
                ]);
            }

            $text = $response['text'] ?? '';

            if (
                ! is_string($text)
                || strlen($text) >
                config('assistant.max_response_bytes')
            ) {
                throw ValidationException::withMessages([
                    'response' => [
                        'Invalid provider response size.',
                    ],
                ]);
            }

            $decoded = json_decode(
                $text,

                true,

                64,

                JSON_THROW_ON_ERROR
            );

            if (! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'response' => [
                        'Invalid structured response.',
                    ],
                ]);
            }

            $sourceKeys = array_column(
                $claim['payload']['source_analysis']['nodes'] ?? [],

                'key'
            );

            $result = $this->builder->build(
                $decoded,

                $claim['row']->mode,

                $sourceKeys
            );
        } catch (
            ValidationException|
            \JsonException $exception
        ) {
            $status = 'rejected';

            $error = 'INVALID_GENERATED_GRAPH';
        }

        // Actual usage must be reconciled even when
        // the generated workflow is rejected.
        $this->finish(
            $claim,

            $status,

            $result,

            $response,

            $error,

            $started
        );
    }

    private function claim(string $id): ?array
    {
        return DB::transaction(function () use ($id) {
            $row = DB::table('assistant_generations')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (
                ! $row
                || $row->status !== 'queued'
                || CarbonImmutable::parse(
                    $row->available_at
                )->isFuture()
            ) {
                return null;
            }

            abort_unless(
                config('assistant.enabled'),

                503
            );

            abort_if(
                CarbonImmutable::parse(
                    $row->created_at
                )->lt(
                    now()->subMinutes(
                        config(
                            'assistant.queue_expiry_minutes'
                        )
                    )
                ),

                409
            );

            $user = User::find($row->created_by);

            abort_unless(
                $user
                && $this->access->canRequest(
                    $user,

                    $row->organization_id,

                    $row->mode
                ),

                403
            );

            if ($row->source_workflow_id) {
                abort_unless(
                    DB::table('workflows')
                        ->where(
                            'id',
                            $row->source_workflow_id
                        )
                        ->where(
                            'organization_id',
                            $row->organization_id
                        )
                        ->where(
                            'status',
                            '!=',
                            'archived'
                        )
                        ->exists(),

                    404
                );
            }

            $credential = AiCredential::query()
                ->whereKey($row->credential_id)
                ->where(
                    'organization_id',
                    $row->organization_id
                )
                ->where(
                    'provider',
                    $row->provider
                )
                ->where('enabled', true)
                ->first();

            abort_unless(
                $credential && $credential->api_key,

                422
            );

            $model = DB::table('ai_models')
                ->where('id', $row->model_catalog_id)
                ->where(
                    'provider',
                    $row->provider
                )
                ->where(
                    'model',
                    $row->model
                )
                ->where('enabled', true)
                ->where(
                    'supports_structured_output',
                    true
                )
                ->first();

            abort_unless($model, 422);

            abort_unless(
                $model->input_price_micros_per_million
                !== null
                && $model->output_price_micros_per_million
                !== null,

                422,

                'Model pricing is required.'
            );

            $maxOutput = min(
                (int) config(
                    'assistant.max_output_tokens'
                ),

                (int) $model->max_output_tokens
            );

            abort_if(
                $maxOutput < 256,

                422,

                'Model output limit is too small.'
            );

            abort_unless(
                (int) $row->prompt_schema_version
                === (int) config(
                    'assistant.schema_version'
                ),

                409,

                'Generation schema changed.'
            );

            $payload = json_decode(
                Crypt::decryptString(
                    $row->request_payload
                ),

                true,

                64,

                JSON_THROW_ON_ERROR
            );

            $schema = $this->schema->schema();

            // Conservative byte-based estimate,
            // not a provider-specific tokenizer.
            $estimatedInputTokens =
                strlen(
                    CanonicalJson::encode([
                        'instructions' => $payload['system_instructions'],

                        'input' => $payload['input'],

                        'schema' => $schema,
                    ])
                ) + 512;

            $this->rateLimiter->acquire(
                $row->organization_id,

                $row->provider
            );

            $inputPrice = (int)
            $model->input_price_micros_per_million;

            $outputPrice = (int)
            $model->output_price_micros_per_million;

            $this->billing->reserveAi(
                organizationId: $row->organization_id,

                nodeExecutionId: $row->id,

                estimatedInputTokens: $estimatedInputTokens,

                maxOutputTokens: $maxOutput,

                inputPriceMicros: $inputPrice,

                outputPriceMicros: $outputPrice,

                subjectType: 'assistant_generation'
            );

            $token = (string) Str::uuid();

            DB::table('assistant_generations')
                ->where('id', $id)
                ->update([
                    'status' => 'running',

                    'lease_token' => $token,

                    'lease_expires_at' => now()->addSeconds(
                        config('assistant.lease_seconds')
                    ),

                    'input_price_micros_per_million' => $inputPrice,

                    'output_price_micros_per_million' => $outputPrice,

                    'started_at' => now(),

                    'updated_at' => now(),
                ]);

            return [
                'row' => $row,

                'lease_token' => $token,

                'payload' => $payload,

                'schema' => $schema,

                'api_key' => $credential->api_key,

                'location' => $credential->location,

                'max_output_tokens' => $maxOutput,

                'input_price' => $inputPrice,

                'output_price' => $outputPrice,
            ];
        });
    }

    private function finish(
        array $claim,
        string $status,
        ?array $result,
        ?array $response,
        ?string $error,
        int $started
    ): void {
        DB::transaction(function () use (
            $claim,
            $status,
            $result,
            $response,
            $error,
            $started
        ) {
            $row = DB::table(
                'assistant_generations'
            )
                ->where('id', $claim['row']->id)
                ->where(
                    'lease_token',
                    $claim['lease_token']
                )
                ->whereIn(
                    'status',
                    ['running', 'unknown']
                )
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return;
            }

            $input = $response['input_tokens']
                ?? null;

            $output = $response['output_tokens']
                ?? null;

            if (
                ! is_int($input)
                || $input < 0
                || ! is_int($output)
                || $output < 0
            ) {
                $input = null;

                $output = null;
            }

            $cost = null;

            if ($input !== null && $output !== null) {
                $cost = BillingMoney::totalCost(
                    $input,

                    $output,

                    $claim['input_price'],

                    $claim['output_price']
                );
            }

            $this->billing->settleAi(
                organizationId: $row->organization_id,

                nodeExecutionId: $row->id,

                actualInputTokens: $input,

                actualOutputTokens: $output,

                subjectType: 'assistant_generation'
            );

            $responseId =
                $response['response_id'] ?? null;

            DB::table('assistant_generations')
                ->where('id', $row->id)
                ->update([
                    'status' => $status,

                    'result_payload' => $result
                        ? Crypt::encryptString(
                            CanonicalJson::encode(
                                $result
                            )
                        )
                        : null,

                    'input_tokens' => $input,

                    'output_tokens' => $output,

                    'estimated_cost_micros' => $cost,

                    'provider_response_id' => is_string($responseId)
                            ? substr(
                                $responseId,
                                0,
                                255
                            )
                            : null,

                    'latency_ms' => (int) (
                        (hrtime(true) - $started)
                        / 1000000
                    ),

                    'error_code' => $error,

                    'lease_token' => null,

                    'lease_expires_at' => null,

                    'finished_at' => now(),

                    'updated_at' => now(),
                ]);
        });
    }

    public function expire(string $id): void
    {
        DB::transaction(function () use ($id) {
            $row = DB::table(
                'assistant_generations'
            )
                ->where('id', $id)
                ->where('status', 'running')
                ->where(
                    'lease_expires_at',
                    '<=',
                    now()
                )
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return;
            }

            $this->billing->settleAi(
                organizationId: $row->organization_id,

                nodeExecutionId: $row->id,

                actualInputTokens: null,

                actualOutputTokens: null,

                subjectType: 'assistant_generation'
            );

            DB::table('assistant_generations')
                ->where('id', $id)
                ->update([
                    'status' => 'unknown',

                    'error_code' => 'WORKER_LEASE_EXPIRED',

                    'finished_at' => now(),

                    'updated_at' => now(),
                ]);
        });
    }
}
