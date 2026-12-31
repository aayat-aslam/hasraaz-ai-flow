<?php

namespace App\Console\Commands;

use App\Models\AiModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddDefaultAiModels extends Command
{
    protected $signature = 'ai:models
        {--replace : Delete every model first, including your own}';

    protected $description =
        'Add the default AI models that are missing. Existing models are not changed';

    public function handle(): int
    {
        $added = DB::transaction(function (): int {
            if ($this->option('replace')) {
                AiModel::query()->delete();
            }

            return $this->add();
        });

        $this->info("{$added} AI models added.");

        return self::SUCCESS;
    }

    private function add(): int
    {
        $added = 0;

        foreach (config('ai.default_models') as $provider => $models) {
            foreach ($models as $model => [$name, $structured, $limit, $input, $output]) {
                $added += (int) AiModel::firstOrCreate([
                    'provider' => $provider,
                    'model' => $model,
                ], [
                    'name' => $name,
                    'supports_structured_output' => $structured,
                    'max_output_tokens' => $limit,
                    'input_price_micros_per_million' => $input,
                    'output_price_micros_per_million' => $output,
                    'enabled' => true,
                ])->wasRecentlyCreated;
            }
        }

        return $added;
    }
}
