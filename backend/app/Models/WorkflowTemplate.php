<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowTemplate extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'created_by',
        'latest_version',
        'marketplace_version_id',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'latest_version' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(
            Organization::class
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function versions(): HasMany
    {
        return $this->hasMany(
            WorkflowTemplateVersion::class,
            'template_id'
        );
    }

    public function marketplaceVersion(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowTemplateVersion::class,
            'marketplace_version_id'
        );
    }
}
