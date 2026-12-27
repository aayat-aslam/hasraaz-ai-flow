<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowExecution extends Model
{
    use HasUuids;

    public const TERMINAL = [
        'succeeded',
        'failed',
        'cancelled',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'input_data' => 'array',
            'output_data' => 'array',
            'version_number' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function workflow(): BelongsTo
    {
        // Runs stay visible and can be cancelled after archiving.
        return $this->belongsTo(Workflow::class)->withTrashed();
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowVersion::class,
            'workflow_version_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(
            NodeExecution::class,
            'execution_id'
        );
    }

    public function isTerminal(): bool
    {
        return in_array(
            $this->status,
            self::TERMINAL,
            true
        );
    }
}
