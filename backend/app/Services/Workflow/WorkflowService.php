<?php

namespace App\Services\Workflow;

use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkflowService
{
    public function __construct(
        private readonly WorkflowGraphValidator $validator
    ) {}

    public function list(
        string $organizationId,
        int $perPage = 15
    ): LengthAwarePaginator {
        return Workflow::query()
            ->where('organization_id', $organizationId)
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
        array $definition
    ): Workflow {
        $this->validator->validateStructure($definition);

        $workflow->draft_definition = $definition;

        if ($workflow->status === 'published') {
            $workflow->status = 'draft';
        }

        $workflow->save();

        return $workflow->fresh();
    }

    public function publish(
        Workflow $workflow,
        int $userId
    ): WorkflowVersion {
        return DB::transaction(function () use (
            $workflow,
            $userId
        ) {
            $lockedWorkflow = Workflow::query()
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            $definition = $lockedWorkflow->draft_definition;

            $this->validator->validateForPublishing($definition);

            $lastVersion = WorkflowVersion::query()
                ->where('workflow_id', $lockedWorkflow->id)
                ->max('version');

            $versionNumber = ((int) $lastVersion) + 1;

            $canonicalJson = json_encode(
                $definition,
                JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_THROW_ON_ERROR
            );

            $version = WorkflowVersion::create([
                'workflow_id' => $lockedWorkflow->id,
                'version' => $versionNumber,
                'definition' => $definition,
                'checksum' => hash('sha256', $canonicalJson),
                'created_by' => $userId,
                'published_at' => now(),
            ]);

            $lockedWorkflow->published_version_id = $version->id;
            $lockedWorkflow->published_at = now();
            $lockedWorkflow->status = 'published';

            $lockedWorkflow->save();

            return $version;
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
        $workflow->delete();
    }
}
