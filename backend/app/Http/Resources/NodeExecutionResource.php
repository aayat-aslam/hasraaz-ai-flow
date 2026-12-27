<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NodeExecutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'node_key' => $this->node_key,

            'node_type' => $this->node_type,

            'status' => $this->status,

            'attempts' => $this->attempts,

            'max_attempts' => $this->max_attempts,

            'branch' => $this->branch,

            'error_message' => $this->error_message,

            'available_at' => $this->available_at,

            'started_at' => $this->started_at,

            'finished_at' => $this->finished_at,
        ];
    }
}
