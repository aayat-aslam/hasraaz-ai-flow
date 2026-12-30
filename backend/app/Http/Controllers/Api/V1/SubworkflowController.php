<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SubworkflowController extends Controller
{
    public function index(Request $request)
    {
        $organization = $request
            ->attributes
            ->get('organization');

        abort_unless(
            $organization instanceof Organization,
            403
        );

        abort_unless(
            $request->user()->hasPermission(
                'workflows.view',
                $organization->id
            ),
            403
        );

        $data = $request->validate([
            'exclude_workflow_id' => [
                'nullable',
                'uuid',
            ],
        ]);

        $query = DB::table('workflow_versions as v')
            ->join(
                'workflows as w',
                'w.id',
                '=',
                'v.workflow_id'
            )
            ->where(
                'w.organization_id',
                $organization->id
            )
            ->where('w.status', '!=', 'archived')
            ->whereNotNull('w.published_version_id')
            ->whereRaw("
                jsonb_array_length(
                    jsonb_path_query_array(
                        v.definition,
                        '$.nodes[*] ? (@.type == \"output\")'
                    )
                ) = 1
            ")
            // Publishing refuses the others, see SubworkflowCompiler.
            ->whereRaw("
                not jsonb_path_exists(
                    v.definition,
                    '$.nodes[*] ? (
                        @.type == \"trigger\"
                        && @.data.mode != null
                        && @.data.mode != \"manual\"
                    )'
                )
            ");

        if (! empty($data['exclude_workflow_id'])) {
            $query->where(
                'w.id',
                '!=',
                $data['exclude_workflow_id']
            );
        }

        return response()->json(
            $query->select([
                'w.id as workflow_id',

                'w.name',

                'v.id as version_id',

                'v.version',

                'v.published_at',
            ])
                ->orderBy('w.name')
                ->orderByDesc('v.version')
                ->paginate(50)
        );
    }
}
