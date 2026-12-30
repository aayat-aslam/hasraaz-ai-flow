<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class WorkflowTemplateVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'template_id',
        'version',
        'name',
        'description',
        'category',
        'definition',
        'checksum',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException(
                'Template versions cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new LogicException(
                'Template versions cannot be deleted.'
            );
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowTemplate::class,
            'template_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }
}
