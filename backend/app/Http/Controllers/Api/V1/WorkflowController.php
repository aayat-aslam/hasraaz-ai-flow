<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWorkflowRequest;
use App\Http\Requests\UpdateWorkflowDraftRequest;
use App\Http\Requests\UpdateWorkflowRequest;
use App\Http\Resources\WorkflowResource;
use App\Http\Resources\WorkflowVersionResource;
use App\Models\Workflow;
use App\Services\Workflow\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkflowController extends Controller
{
    public function __construct(
        private readonly WorkflowService $service
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Workflow::class);

        $organization = $request->attributes
            ->get('organization');

        $workflows = $this->service->list(
            $organization->id,
            (int) $request->query('per_page', 15)
        );

        return WorkflowResource::collection($workflows);
    }

    public function store(StoreWorkflowRequest $request)
    {
        $this->authorize('create', Workflow::class);

        $organization = $request->attributes
            ->get('organization');

        $workflow = $this->service->create(
            $organization->id,
            $request->user()->id,
            $request->validated()
        );

        return (new WorkflowResource($workflow))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Workflow $workflow)
    {
        $this->authorize('view', $workflow);

        return new WorkflowResource(
            $workflow->load([
                'creator',
                'publishedVersion',
            ])->loadCount('versions')
        );
    }

    public function update(
        UpdateWorkflowRequest $request,
        Workflow $workflow
    ) {
        $this->authorize('update', $workflow);

        return new WorkflowResource(
            $this->service->update(
                $workflow,
                $request->validated()
            )
        );
    }

    public function updateDraft(
        UpdateWorkflowDraftRequest $request,
        Workflow $workflow
    ) {
        $this->authorize('update', $workflow);

        return new WorkflowResource(
            $this->service->updateDraft(
                $workflow,
                $request->validated()['definition']
            )
        );
    }

    public function publish(
        Request $request,
        Workflow $workflow
    ) {
        $this->authorize('publish', $workflow);

        $version = $this->service->publish(
            $workflow,
            $request->user()->id
        );

        return response()->json([
            'message' => 'Workflow published successfully.',
            'data' => new WorkflowVersionResource($version),
        ], 201);
    }

    public function versions(Workflow $workflow)
    {
        $this->authorize('viewVersions', $workflow);

        return WorkflowVersionResource::collection(
            $this->service->versions($workflow)
        );
    }

    public function destroy(Workflow $workflow): JsonResponse
    {
        $this->authorize('delete', $workflow);

        $this->service->delete($workflow);

        return response()->json([
            'message' => 'Workflow archived successfully.',
        ]);
    }
}
