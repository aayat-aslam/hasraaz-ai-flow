<?php

namespace App\Services\Templates;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WorkflowImportService
{
    public function __construct(
        private PortableWorkflow $portable
    ) {}

    public function createDraft(
        string $organizationId,
        User $user,
        string $name,
        array $definition,
        string $idempotencyKey,
        string $sourceType = 'import',
        ?string $templateVersionId = null
    ): array {
        $definition = $this->portable->definition(
            $definition
        );

        $hash = CanonicalJson::hash([
            'name' => $name,

            'definition' => $definition,

            'source_type' => $sourceType,

            'template_version_id' => $templateVersionId,
        ]);

        $create = fn () => DB::transaction(function () use (
            $organizationId,
            $user,
            $name,
            $definition,
            $idempotencyKey,
            $sourceType,
            $templateVersionId,
            $hash
        ) {
            DB::table('organizations')
                ->where('id', $organizationId)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = DB::table('workflow_imports')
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
                    'Idempotency key conflicts with an earlier import.'
                );

                return [
                    'workflow_id' => $existing->workflow_id,

                    'replayed' => true,
                ];
            }

            // Only now, because a repeated request finds its own workflow.
            if (DB::table('workflows')
                ->where('organization_id', $organizationId)
                ->where('name', $name)
                ->whereNull('deleted_at')
                ->exists()) {
                $this->nameTaken();
            }

            $workflowId = (string) Str::uuid();

            DB::table('workflows')->insert([
                'id' => $workflowId,

                'organization_id' => $organizationId,

                'created_by' => $user->id,

                'name' => $name,

                'description' => null,

                'status' => 'draft',

                'draft_definition' => CanonicalJson::encode($definition),

                'revision' => 1,

                'published_version_id' => null,

                'created_at' => now(),

                'updated_at' => now(),
            ]);

            DB::table('workflow_imports')->insert([
                'id' => (string) Str::uuid(),

                'organization_id' => $organizationId,

                'created_by' => $user->id,

                'workflow_id' => $workflowId,

                'idempotency_key' => $idempotencyKey,

                'request_hash' => $hash,

                'source_type' => $sourceType,

                'template_version_id' => $templateVersionId,

                'created_at' => now(),
            ]);

            return [
                'workflow_id' => $workflowId,

                'replayed' => false,
            ];
        });

        try {
            return $create();
        } catch (UniqueConstraintViolationException) {
            // Someone else used the name after it was checked.
            $this->nameTaken();
        }
    }

    private function nameTaken(): never
    {
        throw ValidationException::withMessages([
            'name' => [__('validation.unique', ['attribute' => 'name'])],
        ]);
    }
}
