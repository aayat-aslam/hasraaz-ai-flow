<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowVersion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'workflow_id',
        'version',
        'definition',
        'source_definition',
        'subflow_dependencies',
        'checksum',
        'created_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'source_definition' => 'array',
            'subflow_dependencies' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException(
                'Published workflow versions cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new \LogicException(
                'Published workflow versions cannot be deleted.'
            );
        });
    }
}
