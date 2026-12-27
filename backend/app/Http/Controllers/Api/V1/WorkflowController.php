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
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use App\Http\Requests\PublishWorkflowRequest;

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
        string $workflow
    ) {
        $model = $this->findWorkflow(
            $request,
            $workflow
        );

        Gate::authorize('update', $model);

        $result = $this->service->updateDraft(
            $model,
            $request->validated('definition'),
            (int) $request->validated('revision')
        );

        return new WorkflowResource($result);
    }

    public function publish(
        PublishWorkflowRequest $request,
        string $workflow
    ) {
        $model = $this->findWorkflow(
            $request,
            $workflow
        );

        Gate::authorize('publish', $model);

        $result = $this->service->publish(
            $model,
            $request->user()->id,
            (int) $request->validated('revision')
        );

        return response()->json([
            'message' => 'Workflow published successfully.',
            'data' => new WorkflowVersionResource($result['version']),
            'workflow' => new WorkflowResource($result['workflow']),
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

    private function findWorkflow(
        Request $request,
        string $id
    ): Workflow {
        $organization = $request->attributes
            ->get('organization');

        abort_unless(Str::isUuid($id), 404);

        return Workflow::query()
            ->where('organization_id', $organization->id)
            ->where('status', '!=', 'archived')
            ->whereKey($id)
            ->firstOrFail();
    }
}
