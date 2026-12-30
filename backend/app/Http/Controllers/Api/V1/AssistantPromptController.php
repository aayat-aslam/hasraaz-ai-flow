<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Assistant\AssistantAccess;
use App\Services\Assistant\AssistantPromptService;
use Illuminate\Http\Request;

final class AssistantPromptController extends Controller
{
    public function __construct(
        private AssistantAccess $access,

        private AssistantPromptService $prompts,
    ) {}

    private function organization(
        Request $request,
        bool $manage = false
    ): Organization {
        $organization = $request
            ->attributes
            ->get('organization');

        abort_unless(
            $organization instanceof Organization,

            403
        );

        $allowed = $manage
            ? $this->access->canManagePrompts(
                $request->user(),

                $organization->id
            )
            : $this->access->canView(
                $request->user(),

                $organization->id
            );

        abort_unless($allowed, 403);

        return $organization;
    }

    public function index(Request $request)
    {
        return response()->json(
            $this->prompts->listing(
                $this->organization($request)->id
            )
        );
    }

    public function store(Request $request)
    {
        $organization =
            $this->organization(
                $request,
                true
            );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'instructions' => [
                'required',
                'string',
                'max:3000',
            ],
        ]);

        return response()->json([
            'data' => $this->prompts->create(
                $organization->id,

                $request->user()->id,

                $data['name'],

                $data['instructions']
            ),
        ], 201);
    }

    public function version(
        Request $request,
        string $prompt
    ) {
        $organization =
            $this->organization(
                $request,
                true
            );

        $data = $request->validate([
            'expected_version' => [
                'required',
                'integer',
                'min:1',
            ],

            'instructions' => [
                'required',
                'string',
                'max:3000',
            ],
        ]);

        return response()->json([
            'data' => $this->prompts->version(
                $organization->id,

                $prompt,

                $request->user()->id,

                $data['expected_version'],

                $data['instructions']
            ),
        ], 201);
    }

    public function history(
        Request $request,
        string $prompt
    ) {
        $organization =
            $this->organization(
                $request,
                true
            );

        return response()->json(
            $this->prompts->history(
                $organization->id,

                $prompt
            )
        );
    }

    public function archive(
        Request $request,
        string $prompt
    ) {
        $organization =
            $this->organization(
                $request,
                true
            );

        $this->prompts->archive(
            $organization->id,

            $prompt
        );

        return response()->noContent();
    }
}
