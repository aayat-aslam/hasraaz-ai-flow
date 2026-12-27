<?php

namespace App\Console\Commands;

use App\Models\AiModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RegisterAiModel extends Command
{
    protected $signature = 'ai:model
        {provider}
        {model}
        {--name=}
        {--structured}
        {--max-output=2048}
        {--input-micros=}
        {--output-micros=}
        {--disable}';

    protected $description =
        'Register or update an approved AI model';

    public function handle(): int
    {
        $data = Validator::make([
            'provider' => $this->argument('provider'),
            'model' => $this->argument('model'),
            'name' => $this->option('name')
                ?: $this->argument('model'),
            'max_output' => $this->option('max-output'),
            'input_price' => $this->option('input-micros'),
            'output_price' => $this->option('output-micros'),
        ], [
            'provider' => [
                'required',
                Rule::in(config('ai.providers')),
            ],
            'model' => [
                'required',
                'string',
                'max:150',
                'regex:/^[A-Za-z0-9._-]+$/',
            ],
            'name' => 'required|string|max:150',
            'max_output' => 'required|integer|min:1|max:'
                . config('ai.max_output_tokens'),
            'input_price' => 'nullable|integer|min:0|max:1000000000',
            'output_price' => 'nullable|integer|min:0|max:1000000000',
        ])->validate();

        AiModel::updateOrCreate([
            'provider' => $data['provider'],
            'model' => $data['model'],
        ], [
            'name' => $data['name'],

            'supports_structured_output' =>
                (bool) $this->option('structured'),

            'max_output_tokens' =>
                $data['max_output'],

            'input_price_micros_per_million' =>
                $data['input_price'] ?? null,

            'output_price_micros_per_million' =>
                $data['output_price'] ?? null,

            'enabled' => !$this->option('disable'),
        ]);

        $this->info('AI model catalog updated.');

        return self::SUCCESS;
    }
}
