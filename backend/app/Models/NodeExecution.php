<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class NodeExecution extends Model
{
    use HasUuids;

    public const ACTIVE = [
        'pending',
        'ready',
        'running',
        'retry_wait',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'input_data' => 'array',
            'output_data' => 'array',
            'available_at' => 'datetime',
            'lease_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowExecution::class,
            'execution_id'
        );
    }

    public function httpCall(): HasOne
    {
        return $this->hasOne(\App\Models\HttpNodeCall::class);
    }

    public function connectorCall(): HasOne
    {
        return $this->hasOne(
            \App\Models\ConnectorCall::class
        );
    }
}
