<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ConnectorCall extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'connection_id',
        'execution_id',
        'node_execution_id',
        'provider',
        'action',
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
}
