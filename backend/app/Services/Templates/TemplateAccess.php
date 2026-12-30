<?php

namespace App\Services\Templates;

use App\Models\WorkflowTemplateVersion;
use Illuminate\Support\Facades\DB;

final class TemplateAccess
{
    public function version(
        string $organizationId,
        string $templateId,
        string $versionId
    ): WorkflowTemplateVersion {
        $version = WorkflowTemplateVersion::query()
            ->with('template')
            ->where('id', $versionId)
            ->where('template_id', $templateId)
            ->firstOrFail();

        $template = $version->template;

        abort_if(
            $template->archived_at,
            404
        );

        if (
            $template->organization_id
            === $organizationId
        ) {
            return $version;
        }

        if (
            $template->marketplace_version_id
            === $version->id
        ) {
            return $version;
        }

        $shared = DB::table('workflow_template_shares')
            ->where('template_id', $templateId)
            ->where('version_id', $versionId)
            ->where(
                'recipient_organization_id',
                $organizationId
            )
            ->exists();

        abort_unless(
            $shared,
            404
        );

        return $version;
    }

    public function listing(
        string $organizationId,
        string $scope,
        ?string $search = null,
        ?string $category = null
    ) {
        $query = DB::table('workflow_templates as t')
            ->whereNull('t.archived_at');

        if ($scope === 'library') {
            $query->where(
                't.organization_id',
                $organizationId
            );

            $query->join(
                'workflow_template_versions as v',
                function ($join) {
                    $join->on(
                        'v.template_id',
                        '=',
                        't.id'
                    )->on(
                        'v.version',
                        '=',
                        't.latest_version'
                    );
                }
            );
        } elseif ($scope === 'shared') {
            $query->join(
                'workflow_template_shares as s',
                's.template_id',
                '=',
                't.id'
            );

            $query->where(
                's.recipient_organization_id',
                $organizationId
            );

            $query->join(
                'workflow_template_versions as v',
                'v.id',
                '=',
                's.version_id'
            );
        } else {
            $query->join(
                'workflow_template_versions as v',
                'v.id',
                '=',
                't.marketplace_version_id'
            );
        }

        if ($search !== null && $search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where(
                    'v.name',
                    'ilike',
                    '%'.$search.'%'
                )->orWhere(
                    'v.description',
                    'ilike',
                    '%'.$search.'%'
                );
            });
        }

        if ($category) {
            $query->where('v.category', $category);
        }

        return $query
            ->select([
                't.id as template_id',
                'v.id as version_id',
                'v.version',
                'v.name',
                'v.description',
                'v.category',
                'v.checksum',
                'v.created_at',
            ])
            ->orderByDesc('v.created_at')
            ->orderBy('v.id')
            ->paginate(20);
    }
}
