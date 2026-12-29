<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Workflow;
use App\Services\Execution\RunFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RunFileController extends Controller
{
    /** Saves an image to use in the input of a run. */
    public function store(Request $request, string $workflow): JsonResponse
    {
        $organizationId = $request->attributes->get('organization')->id;

        $model = Workflow::query()
            ->where('organization_id', $organizationId)
            ->whereKey($workflow)
            ->firstOrFail();

        Gate::authorize('execute', $model);

        $request->validate([
            'image' => [
                'bail',
                'required',
                'file',
                'mimes:jpg,png,webp',
                'max:2048',
            ],
        ], [
            'image.uploaded' => 'The image must not be larger than 2 MB.',
            'image.mimes' => 'The image must be a JPG, PNG or WebP file.',
            'image.max' => 'The image must not be larger than 2 MB.',
        ]);

        return response()->json([
            'data' => RunFiles::store(
                $organizationId,
                $request->file('image')
            ),
        ], 201);
    }
}
