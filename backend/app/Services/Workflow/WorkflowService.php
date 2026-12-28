<?php

namespace App\Services\Workflow;

use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Connectors\ConnectorConfiguration;
use App\Services\Execution\NodeRegistry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkflowService
{
    public function __construct(
        private readonly WorkflowGraphValidator $validator,
        private readonly NodeRegistry $registry
    ) {}

    public function list(
        string $organizationId,
        int $perPage = 15
    ): LengthAwarePaginator {
        return Workflow::query()
            ->where('organization_id', $organizationId)
            ->where('status', '!=', 'archived')
            ->with(['creator', 'publishedVersion'])
            ->latest()
            ->paginate(min($perPage, 100));
    }

    public function create(
        string $organizationId,
        int $userId,
        array $data
    ): Workflow {
        return Workflow::create([
            'organization_id' => $organizationId,
            'created_by' => $userId,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => 'draft',
            'draft_definition' => [
                'nodes' => [],
                'edges' => [],
                'settings' => [],
            ],
        ]);
    }

    public function update(
        Workflow $workflow,
        array $data
    ): Workflow {
        $workflow->fill($data);
        $workflow->save();

        return $workflow->fresh([
            'creator',
            'publishedVersion',
        ]);
    }

    public function updateDraft(
        Workflow $workflow,
        array $definition,
        int $expectedRevision
    ): Workflow {
        $this->validator->validateStructure($definition);

        return DB::transaction(function () use (
            $workflow,
            $definition,
            $expectedRevision
        ) {
            $lockedWorkflow = Workflow::query()
                ->where('organization_id', $workflow->organization_id)
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($lockedWorkflow->status === 'archived', 404);

            $this->checkRevision(
                $lockedWorkflow,
                $expectedRevision
            );

            $lockedWorkflow->draft_definition = $definition;
            $lockedWorkflow->status = 'draft';
            $lockedWorkflow->revision++;

            $lockedWorkflow->save();

            return $lockedWorkflow;
        }, 3);
    }


    public function publish(
        Workflow $workflow,
        int $userId,
        int $expectedRevision
    ): array {
        return DB::transaction(function () use (
            $workflow,
            $userId,
            $expectedRevision
        ) {
            $lockedWorkflow = Workflow::query()
                ->where('organization_id', $workflow->organization_id)
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($lockedWorkflow->status === 'archived', 404);

            $this->checkRevision(
                $lockedWorkflow,
                $expectedRevision
            );

            $definition = $lockedWorkflow->draft_definition;

            $this->validator->validateForPublishing(
                $definition
            );

            // Don't publish a workflow that could never run.
            $this->registry->validateExecutable(
                $definition,
                $lockedWorkflow->organization_id
            );

            // The connection must be active and belong to this organization.
            foreach ($definition['nodes'] as $node) {
                if ($node['type'] === 'connector') {
                    ConnectorConfiguration::resolve(
                        $node,
                        $lockedWorkflow->organization_id
                    );
                }
            }

            $lastVersion = WorkflowVersion::query()
                ->where('workflow_id', $lockedWorkflow->id)
                ->max('version');

            $version = WorkflowVersion::create([
                'workflow_id' => $lockedWorkflow->id,
                'version' => ((int) $lastVersion) + 1,
                'definition' => $definition,

                'checksum' => hash(
                    'sha256',
                    json_encode(
                        $definition,
                        JSON_THROW_ON_ERROR
                    )
                ),

                'created_by' => $userId,
                'published_at' => now(),
            ]);

            $lockedWorkflow->published_version_id =
                $version->id;

            $lockedWorkflow->published_at = now();
            $lockedWorkflow->status = 'published';
            $lockedWorkflow->revision++;

            $lockedWorkflow->save();

            return [
                'version' => $version,
                'workflow' => $lockedWorkflow,
            ];
        }, 3);
    }

    public function versions(
        Workflow $workflow
    ) {
        return $workflow->versions()->paginate(20);
    }

    /**
     * Archive the workflow. The row and its published versions are kept.
     */
    public function delete(Workflow $workflow): void
    {
        DB::transaction(function () use ($workflow) {
            $locked = Workflow::query()
                ->whereKey($workflow->id)
                ->where('organization_id', $workflow->organization_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->status = 'archived';
            $locked->revision++;

            $locked->save();

            // Soft delete, so it can no longer be opened and its name is free.
            $locked->delete();
        });
    }

    private function checkRevision(
        Workflow $workflow,
        int $expectedRevision
    ): void {
        if ($workflow->revision !== $expectedRevision) {
            abort(
                409,
                'This workflow has changed. Reload the latest revision.'
            );
        }
    }
}
