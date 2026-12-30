<?php

namespace App\Console\Commands;

use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReviewWorkflowTemplate extends Command
{
    protected $signature = '
        templates:review
        {versionId}
        {--publish=}
    ';

    protected $description =
        'Review or approve an immutable marketplace template version';

    public function handle(): int
    {
        $version = WorkflowTemplateVersion::query()
            ->with('template')
            ->whereKey(
                $this->argument('versionId')
            )
            ->firstOrFail();

        $expectedChecksum = $this->option('publish');

        if (! $expectedChecksum) {
            $this->line(json_encode([
                'version_id' => $version->id,

                'template_id' => $version->template_id,

                'name' => $version->name,

                'description' => $version->description,

                'category' => $version->category,

                'version' => $version->version,

                'checksum' => $version->checksum,

                'definition' => $version->definition,

            ], JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if (! hash_equals(
            $version->checksum,
            $expectedChecksum
        )) {
            $this->error('Checksum mismatch.');

            return self::FAILURE;
        }

        if (! $this->confirm(
            'Approve this reviewed version for marketplace publication?'
        )) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($version) {
            $template = WorkflowTemplate::query()
                ->whereKey($version->template_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($template->archived_at, 409);

            $template->update([
                'marketplace_version_id' => $version->id,
            ]);
        });

        $this->info(
            'Template version published to marketplace.'
        );

        return self::SUCCESS;
    }
}
