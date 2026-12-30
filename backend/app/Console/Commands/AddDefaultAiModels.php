<?php

namespace App\Console\Commands;

use App\Models\AiModel;
use Illuminate\Console\Command;

class AddDefaultAiModels extends Command
{
    protected $signature = 'ai:models';

    protected $description =
        'Add the default AI models that are missing. Existing models are not changed';

    public function handle(): int
    {
        $added = 0;

        foreach (config('ai.default_models') as $provider => $models) {
            foreach ($models as $model => [$name, $structured, $input, $output]) {
                $added += (int) AiModel::firstOrCreate([
                    'provider' => $provider,
                    'model' => $model,
                ], [
                    'name' => $name,
                    'supports_structured_output' => $structured,
                    'max_output_tokens' => config('ai.max_output_tokens'),
                    'input_price_micros_per_million' => $input,
                    'output_price_micros_per_million' => $output,
                    'enabled' => true,
                ])->wasRecentlyCreated;
            }
        }

        $this->info("{$added} AI models added.");

        return self::SUCCESS;
    }
}
