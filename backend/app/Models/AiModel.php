<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'supports_structured_output' => 'boolean',
            'max_output_tokens' => 'integer',
            'input_price_micros_per_million' => 'integer',
            'output_price_micros_per_million' => 'integer',
        ];
    }
}
