<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class IntegrationConnection extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'created_by',
        'provider',
        'name',
        'status',
        'secrets',
        'settings',
        'scopes',
        'expires_at',
        'credential_version',
        'installation_key',
    ];

    protected $hidden = [
        'secrets',
        'settings',
        'installation_key',
    ];

    protected function casts(): array
    {
        return [
            'secrets' => 'encrypted:array',
            'settings' => 'array',
            'scopes' => 'array',
            'expires_at' => 'immutable_datetime',
            'credential_version' => 'integer',
        ];
    }
}
