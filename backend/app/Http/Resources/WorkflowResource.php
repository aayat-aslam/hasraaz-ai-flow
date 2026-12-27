<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkflowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status,

            'draft_definition' => $this->draft_definition,

            'published_version_id' => $this->published_version_id,

            'published_version' => $this->whenLoaded(
                'publishedVersion',
                fn () => $this->publishedVersion
                    ? new WorkflowVersionResource(
                        $this->publishedVersion
                    )
                    : null
            ),

            'versions_count' => $this->whenCounted('versions'),

            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),

            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
