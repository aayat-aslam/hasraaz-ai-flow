<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AssistantPromptService
{
    public function listing(string $organizationId)
    {
        return DB::table('assistant_prompts as p')
            ->join(
                'assistant_prompt_versions as v',

                function ($join) {
                    $join->on(
                        'v.prompt_id',
                        '=',
                        'p.id'
                    )->on(
                        'v.version',
                        '=',
                        'p.latest_version'
                    );
                }
            )
            ->where(
                'p.organization_id',
                $organizationId
            )
            ->whereNull('p.archived_at')
            ->select([
                'p.id',
                'p.name',

                'v.id as version_id',

                'v.version',

                'p.updated_at',
            ])
            ->orderBy('p.name')
            ->paginate(30);
    }

    public function create(
        string $organizationId,
        int $userId,
        string $name,
        string $instructions
    ): array {
        return DB::transaction(function () use (
            $organizationId,
            $userId,
            $name,
            $instructions
        ) {
            $promptId = (string) Str::uuid();

            DB::table('assistant_prompts')->insert([
                'id' => $promptId,

                'organization_id' => $organizationId,

                'created_by' => $userId,

                'name' => $name,

                'latest_version' => 0,

                'created_at' => now(),

                'updated_at' => now(),
            ]);

            return $this->append(
                $promptId,

                $userId,

                1,

                $instructions
            );
        });
    }

    public function version(
        string $organizationId,
        string $promptId,
        int $userId,
        int $expectedVersion,
        string $instructions
    ): array {
        return DB::transaction(function () use (
            $organizationId,
            $promptId,
            $userId,
            $expectedVersion,
            $instructions
        ) {
            $prompt = DB::table(
                'assistant_prompts'
            )
                ->where('id', $promptId)
                ->where(
                    'organization_id',
                    $organizationId
                )
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (int) $prompt->latest_version
                === $expectedVersion,
                409,
                'Prompt version conflict.'
            );

            return $this->append(
                $promptId,

                $userId,

                $expectedVersion + 1,

                $instructions
            );
        });
    }

    private function append(
        string $promptId,
        int $userId,
        int $version,
        string $instructions
    ): array {
        $versionId = (string) Str::uuid();

        DB::table(
            'assistant_prompt_versions'
        )->insert([
            'id' => $versionId,

            'prompt_id' => $promptId,

            'version' => $version,

            'instructions' => Crypt::encryptString($instructions),

            'created_by' => $userId,

            'created_at' => now(),
        ]);

        DB::table('assistant_prompts')
            ->where('id', $promptId)
            ->update([
                'latest_version' => $version,

                'updated_at' => now(),
            ]);

        return [
            'id' => $promptId,

            'version_id' => $versionId,

            'version' => $version,
        ];
    }

    public function instructions(
        string $organizationId,
        ?string $versionId
    ): string {
        if (! $versionId) {
            return '';
        }

        $record = DB::table(
            'assistant_prompt_versions as v'
        )
            ->join(
                'assistant_prompts as p',

                'p.id',

                '=',

                'v.prompt_id'
            )
            ->where(
                'p.organization_id',
                $organizationId
            )
            ->whereNull('p.archived_at')
            ->where('v.id', $versionId)
            ->select('v.instructions')
            ->firstOrFail();

        return Crypt::decryptString(
            $record->instructions
        );
    }

    public function history(
        string $organizationId,
        string $promptId
    ) {
        $prompt = DB::table('assistant_prompts')
            ->where('id', $promptId)
            ->where(
                'organization_id',
                $organizationId
            )
            ->firstOrFail();

        return DB::table(
            'assistant_prompt_versions'
        )
            ->where('prompt_id', $prompt->id)
            ->select([
                'id',

                'version',

                'created_at',
            ])
            ->orderByDesc('version')
            ->paginate(30);
    }

    public function archive(
        string $organizationId,
        string $promptId
    ): void {
        $updated = DB::table('assistant_prompts')
            ->where('id', $promptId)
            ->where(
                'organization_id',
                $organizationId
            )
            ->whereNull('archived_at')
            ->update([
                'archived_at' => now(),

                'updated_at' => now(),
            ]);

        abort_unless($updated, 404);
    }
}
