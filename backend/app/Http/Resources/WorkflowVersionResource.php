<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkflowVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workflow_id' => $this->workflow_id,
            'version' => $this->version,
            // As the user made it. Runs use the compiled definition.
            'definition' => $this->source_definition ?? $this->definition,
            'subflow_dependencies' => $this->subflow_dependencies ?? [],
            'checksum' => $this->checksum,
            'created_by' => $this->created_by,
            'published_at' => $this->published_at,
        ];
    }
}
