<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class AiCall extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = [
        'result_payload',
    ];

    protected function casts(): array
    {
        return [
            'result_payload' => 'encrypted:array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cached_input_tokens' => 'integer',
            'cache_creation_tokens' => 'integer',
            'input_price_micros_per_million' => 'integer',
            'output_price_micros_per_million' => 'integer',
            'estimated_cost_micros' => 'integer',
            'finished_at' => 'datetime',
        ];
    }
}
