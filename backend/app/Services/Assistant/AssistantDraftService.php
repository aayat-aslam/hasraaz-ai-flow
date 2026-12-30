<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Services\Execution\SubworkflowCompiler;
use App\Services\Templates\CanonicalJson;
use App\Services\Workflow\WorkflowGraphValidator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssistantDraftService
{
    public function __construct(
        private WorkflowGraphValidator $validator,

        private SubworkflowCompiler $compiler,
    ) {}

    public function apply(
        string $organizationId,
        User $user,
        string $generationId,
        ?string $name = null
    ): array {
        abort_unless(
            $user->hasPermission(
                'workflows.create',
                $organizationId
            ),

            403
        );

        $create = fn () => DB::transaction(function () use (
            $organizationId,
            $user,
            $generationId,
            $name
        ) {
            $generation = DB::table(
                'assistant_generations'
            )
                ->where('id', $generationId)
                ->where(
                    'organization_id',
                    $organizationId
                )
                ->where('created_by', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($generation->applied_workflow_id) {
                abort_unless(
                    DB::table('workflows')
                        ->where(
                            'id',
                            $generation->applied_workflow_id
                        )
                        ->where(
                            'organization_id',
                            $organizationId
                        )
                        ->exists(),

                    409,

                    'Previously created workflow is unavailable.'
                );

                return [
                    'workflow_id' => $generation->applied_workflow_id,

                    'replayed' => true,
                ];
            }

            abort_unless(
                $generation->status === 'completed'
                && $generation->mode !== 'review'
                && $generation->result_payload,

                409,

                'Generation cannot create a workflow.'
            );

            $result = json_decode(
                Crypt::decryptString(
                    $generation->result_payload
                ),

                true,

                64,

                JSON_THROW_ON_ERROR
            );

            $definition =
                $result['definition'] ?? null;

            abort_unless(
                is_array($definition),

                422
            );

            // The editor shows the hint until the node is configured.
            foreach ($definition['nodes'] as &$node) {
                $hint = $result['configuration_hints'][$node['id']] ?? '';

                if (
                    ($node['data']['needs_configuration'] ?? false) === true
                    && $hint !== ''
                ) {
                    $node['data']['configuration_hint'] = $hint;
                }
            }

            unset($node);

            $this->compiler->assertAuthoredGraph(
                $definition
            );

            $this->validator->validateStructure(
                $definition
            );

            $workflowId = (string) Str::uuid();

            DB::table('workflows')->insert([
                'id' => $workflowId,

                'organization_id' => $organizationId,

                'created_by' => $user->id,

                'name' => $name ?: $result['title'],

                'description' => $result['summary'],

                'draft_definition' => CanonicalJson::encode(
                    $definition
                ),

                'status' => 'draft',

                'revision' => 1,

                'published_version_id' => null,

                'created_at' => now(),

                'updated_at' => now(),
            ]);

            DB::table('assistant_generations')
                ->where('id', $generationId)
                ->update([
                    'applied_workflow_id' => $workflowId,

                    'updated_at' => now(),
                ]);

            return [
                'workflow_id' => $workflowId,

                'replayed' => false,
            ];
        });

        try {
            return $create();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => [__('validation.unique', ['attribute' => 'name'])],
            ]);
        }
    }
}
