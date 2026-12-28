<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OAuthAttempt extends Model
{
    use HasUuids;

    // Laravel would guess "o_auth_attempts".
    protected $table = 'oauth_attempts';

    protected $fillable = [
        'organization_id',
        'user_id',
        'provider',
        'connection_name',
        'state_hash',
        'proof_hash',
        'code_verifier',
        'expires_at',
        'consumed_at',
    ];

    protected $hidden = [
        'state_hash',
        'proof_hash',
        'code_verifier',
    ];

    protected function casts(): array
    {
        return [
            'code_verifier' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
