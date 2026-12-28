<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkflowExecutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'organization_id' => $this->organization_id,

            'workflow_id' => $this->workflow_id,

            'workflow_name' => $this->whenLoaded(
                'workflow',
                fn () => $this->workflow->name
            ),

            'workflow_version_id' => $this->workflow_version_id,

            'version_number' => $this->version_number,

            'trigger_type' => $this->trigger_type,

            'status' => $this->status,

            'output_data' => $this->output_data,

            'error_message' => $this->error_message,

            'started_at' => $this->started_at,

            'finished_at' => $this->finished_at,

            'created_at' => $this->created_at,

            'nodes' => NodeExecutionResource::collection(
                $this->whenLoaded('nodes')
            ),
        ];
    }
}
