<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Workflow extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'created_by',
        'name',
        'description',
        'status',
        'draft_definition',
        'published_version_id',
        'published_at',
        'revision',
    ];

    // Matches the database default, so new workflows return it too.
    protected $attributes = [
        'revision' => 0,
    ];

    protected function casts(): array
    {
        return [
            'draft_definition' => 'array',
            'published_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class)
            ->orderByDesc('version');
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowVersion::class,
            'published_version_id'
        );
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function executions(): HasMany
    {
        return $this->hasMany(
            WorkflowExecution::class
        );
    }

    public function trigger(): HasOne
    {
        return $this->hasOne(\App\Models\WorkflowTrigger::class);
    }
}
