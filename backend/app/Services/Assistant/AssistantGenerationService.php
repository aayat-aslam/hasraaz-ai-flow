<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Models\Workflow;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingEntitlements;
use App\Services\Templates\CanonicalJson;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AssistantGenerationService
{
    public function __construct(
        private AssistantAccess $access,

        private AssistantPromptService $prompts,

        private AssistantPromptFactory $factory,

        private WorkflowGraphAnalysis $analysis,

        private BillingAccounts $accounts,

        private BillingEntitlements $entitlements,
    ) {}

    public function submit(
        string $organizationId,
        User $user,
        array $data,
        string $idempotencyKey
    ): array {
        abort_unless(
            config('assistant.enabled'),

            503,

            'AI assistant is unavailable.'
        );

        abort_unless(
            $this->access->canRequest(
                $user,

                $organizationId,

                $data['mode']
            ),

            403
        );

        $hash = CanonicalJson::hash($data);

        return DB::transaction(function () use (
            $organizationId,
            $user,
            $data,
            $idempotencyKey,
            $hash
        ) {
            $account = $this->accounts->lock(
                $organizationId
            );

            $existing = DB::table(
                'assistant_generations'
            )
                ->where(
                    'organization_id',
                    $organizationId
                )
                ->where('created_by', $user->id)
                ->where(
                    'idempotency_key',
                    $idempotencyKey
                )
                ->first();

            if ($existing) {
                abort_unless(
                    hash_equals(
                        $existing->request_hash,
                        $hash
                    ),

                    409,

                    'Idempotency key conflict.'
                );

                return [
                    'id' => $existing->id,

                    'status' => $existing->status,

                    'replayed' => true,
                ];
            }

            $this->entitlements->requirePlan(
                $organizationId,

                $account
            );

            $pending = DB::table(
                'assistant_generations'
            )
                ->where(
                    'organization_id',
                    $organizationId
                )
                ->whereIn(
                    'status',
                    ['queued', 'running']
                )
                ->count();

            abort_if(
                $pending >= config(
                    'assistant.max_pending_per_organization'
                ),

                429,

                'Too many pending generation requests.'
            );

            $model = DB::table('ai_models')
                ->where('id', $data['model_id'])
                ->where('enabled', true)
                ->where(
                    'supports_structured_output',
                    true
                )
                ->firstOrFail();

            DB::table('ai_credentials')
                ->where('id', $data['credential_id'])
                ->where(
                    'organization_id',
                    $organizationId
                )
                ->where(
                    'provider',
                    $model->provider
                )
                ->where('enabled', true)
                ->firstOrFail();

            $source = null;

            if ($data['mode'] !== 'generate') {
                $workflow = Workflow::query()
                    ->whereKey(
                        $data['workflow_id']
                    )
                    ->where(
                        'organization_id',
                        $organizationId
                    )
                    ->firstOrFail();

                abort_if(
                    $workflow->status === 'archived',
                    409
                );

                abort_unless(
                    (int) $workflow->revision ===
                    (int) $data['expected_revision'],

                    409,

                    'Source workflow has changed.'
                );

                $source = $this->analysis->analyze(
                    $workflow->draft_definition
                );
            }

            $preset = $this->prompts->instructions(
                $organizationId,

                $data['prompt_version_id'] ?? null
            );

            $payload = [
                'user_prompt' => $data['prompt'],

                'system_instructions' => $this->factory->instructions(
                    $data['mode']
                ),

                'input' => $this->factory->input(
                    $data['prompt'],

                    $preset,

                    $source
                ),

                'source_analysis' => $source,
            ];

            $id = (string) Str::uuid();

            DB::table('assistant_generations')->insert([
                'id' => $id,

                'organization_id' => $organizationId,

                'created_by' => $user->id,

                'idempotency_key' => $idempotencyKey,

                'request_hash' => $hash,

                'mode' => $data['mode'],

                'status' => 'queued',

                'provider' => $model->provider,

                'model_catalog_id' => $model->id,

                'model' => $model->model,

                'credential_id' => $data['credential_id'],

                'prompt_version_id' => $data['prompt_version_id'] ?? null,

                'source_workflow_id' => $data['workflow_id'] ?? null,

                'source_revision' => $data['expected_revision'] ?? null,

                'prompt_schema_version' => config('assistant.schema_version'),

                'request_payload' => Crypt::encryptString(
                    CanonicalJson::encode($payload)
                ),

                'available_at' => now(),

                'created_at' => now(),

                'updated_at' => now(),
            ]);

            return [
                'id' => $id,

                'status' => 'queued',

                'replayed' => false,
            ];
        });
    }
}
