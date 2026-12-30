<?php

namespace App\Services\Templates;

use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateVersion;
use Illuminate\Support\Facades\DB;

final class TemplateService
{
    public function __construct(
        private PortableWorkflow $portable
    ) {}

    public function create(
        Workflow $workflow,
        User $user,
        array $metadata
    ): WorkflowTemplateVersion {
        $definition = $this->portable->definition(
            $workflow->draft_definition
        );

        return DB::transaction(function () use (
            $workflow,
            $user,
            $metadata,
            $definition
        ) {
            $template = WorkflowTemplate::create([
                'organization_id' => $workflow->organization_id,

                'created_by' => $user->id,

                'latest_version' => 0,
            ]);

            return $this->appendVersion(
                $template,
                $user,
                $metadata,
                $definition
            );
        });
    }

    public function version(
        WorkflowTemplate $template,
        Workflow $workflow,
        User $user,
        array $metadata,
        int $expectedVersion
    ): WorkflowTemplateVersion {
        abort_unless(
            $workflow->organization_id
            === $template->organization_id,
            404
        );

        $definition = $this->portable->definition(
            $workflow->draft_definition
        );

        return DB::transaction(function () use (
            $template,
            $user,
            $metadata,
            $definition,
            $expectedVersion
        ) {
            $locked = WorkflowTemplate::query()
                ->whereKey($template->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $locked->archived_at,
                409,
                'Template is archived.'
            );

            abort_unless(
                $locked->latest_version
                === $expectedVersion,
                409,
                'Template version conflict. Refresh and retry.'
            );

            return $this->appendVersion(
                $locked,
                $user,
                $metadata,
                $definition
            );
        });
    }

    private function appendVersion(
        WorkflowTemplate $template,
        User $user,
        array $metadata,
        array $definition
    ): WorkflowTemplateVersion {
        $versionNumber =
            $template->latest_version + 1;

        $snapshot = [
            'name' => $metadata['name'],

            'description' => $metadata['description'] ?? null,

            'category' => $metadata['category'],

            'definition' => $definition,
        ];

        $version = WorkflowTemplateVersion::create([
            'template_id' => $template->id,

            'version' => $versionNumber,

            ...$snapshot,

            'checksum' => CanonicalJson::hash($snapshot),

            'created_by' => $user->id,
        ]);

        $template->update([
            'latest_version' => $versionNumber,
        ]);

        return $version;
    }

    public function share(
        WorkflowTemplate $template,
        string $versionId,
        string $recipientOrganizationId,
        User $user
    ): void {
        DB::transaction(function () use (
            $template,
            $versionId,
            $recipientOrganizationId,
            $user
        ) {
            $locked = WorkflowTemplate::query()
                ->whereKey($template->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($locked->archived_at, 409);

            abort_if(
                $locked->organization_id
                === $recipientOrganizationId,
                422,
                'Template is already available to this organization.'
            );

            $locked->versions()
                ->whereKey($versionId)
                ->firstOrFail();

            abort_unless(
                DB::table('organizations')
                    ->where(
                        'id',
                        $recipientOrganizationId
                    )
                    ->exists(),
                422,
                'No organization has this ID. Check it and try again.'
            );

            DB::table('workflow_template_shares')
                ->updateOrInsert([
                    'template_id' => $locked->id,

                    'recipient_organization_id' => $recipientOrganizationId,
                ], [
                    'version_id' => $versionId,

                    'granted_by' => $user->id,

                    'created_at' => now(),

                    'updated_at' => now(),
                ]);
        });
    }

    public function revoke(
        WorkflowTemplate $template,
        string $recipientOrganizationId
    ): void {
        DB::transaction(function () use (
            $template,
            $recipientOrganizationId
        ) {
            WorkflowTemplate::query()
                ->whereKey($template->id)
                ->lockForUpdate()
                ->firstOrFail();

            DB::table('workflow_template_shares')
                ->where('template_id', $template->id)
                ->where(
                    'recipient_organization_id',
                    $recipientOrganizationId
                )
                ->delete();
        });
    }

    public function archive(
        WorkflowTemplate $template
    ): void {
        DB::transaction(function () use ($template) {
            $locked = WorkflowTemplate::query()
                ->whereKey($template->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->update([
                'archived_at' => now(),

                'marketplace_version_id' => null,
            ]);

            DB::table('workflow_template_shares')
                ->where('template_id', $template->id)
                ->delete();
        });
    }

    public function unlist(
        WorkflowTemplate $template
    ): void {
        DB::transaction(function () use ($template) {
            $locked = WorkflowTemplate::query()
                ->whereKey($template->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->update([
                'marketplace_version_id' => null,
            ]);
        });
    }
}
