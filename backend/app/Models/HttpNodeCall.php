<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HttpNodeCall extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'execution_id',
        'node_execution_id',
        'method',
        'destination_host',
        'status',
        'response_status',
        'result_payload',
        'error_code',
        'finished_at',
    ];

    protected $hidden = [
        'result_payload',
    ];

    protected function casts(): array
    {
        return [
            'result_payload' => 'encrypted:array',
            'response_status' => 'integer',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowExecution::class,
            'execution_id'
        );
    }

    public function nodeExecution(): BelongsTo
    {
        return $this->belongsTo(NodeExecution::class);
    }
}
