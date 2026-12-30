<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiCredential extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'created_by',
        'provider',
        'name',
        'api_key',
        'location',
        'enabled',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'enabled' => 'boolean',
        ];
    }
}
