<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use App\Services\Assistant\AssistantPromptService;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AssistantPromptTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A new organization needs the owner role.
        $this->seed(RolePermissionSeeder::class);
    }

    private function tenant(): array
    {
        $user = User::factory()->create();

        app(OrganizationService::class)
            ->createForUser(
                $user,

                'Prompt Test '.Str::random(8)
            );

        $org = DB::table(
            'organization_members'
        )
            ->where('user_id', $user->id)
            ->value('organization_id');

        return [$user, $org];
    }

    public function test_prompt_instructions_are_encrypted(): void
    {
        [$user, $org] = $this->tenant();

        $service = app(
            AssistantPromptService::class
        );

        $result = $service->create(
            $org,

            $user->id,

            'Cost guidance',

            'Minimize unnecessary AI calls.'
        );

        $stored = DB::table(
            'assistant_prompt_versions'
        )
            ->where(
                'id',

                $result['version_id']
            )
            ->value('instructions');

        $this->assertNotSame(
            'Minimize unnecessary AI calls.',

            $stored
        );

        $this->assertSame(
            'Minimize unnecessary AI calls.',

            $service->instructions(
                $org,

                $result['version_id']
            )
        );
    }

    public function test_old_prompt_version_is_preserved(): void
    {
        [$user, $org] = $this->tenant();

        $service = app(
            AssistantPromptService::class
        );

        $first = $service->create(
            $org,

            $user->id,

            'Reliability',

            'Validate every input.'
        );

        $second = $service->version(
            $org,

            $first['id'],

            $user->id,

            1,

            'Add validation and retry guidance.'
        );

        $this->assertSame(
            2,

            $second['version']
        );

        $this->assertSame(
            'Validate every input.',

            $service->instructions(
                $org,

                $first['version_id']
            )
        );
    }

    #[TestWith(['update'])]
    #[TestWith(['delete'])]
    public function test_database_blocks_changes_to_prompt_versions(string $change): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The trigger only exists on Postgres.');
        }

        [$user, $org] = $this->tenant();
        app(AssistantPromptService::class)->create($org, $user->id, 'Style', 'Short names');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('immutable');

        $versions = DB::table('assistant_prompt_versions');
        $change === 'update' ? $versions->update(['version' => 99]) : $versions->delete();
    }

    public function test_cross_tenant_prompt_access_is_denied(): void
    {
        [$owner, $orgA] = $this->tenant();

        [, $orgB] = $this->tenant();

        $service = app(
            AssistantPromptService::class
        );

        $result = $service->create(
            $orgA,

            $owner->id,

            'Private preset',

            'Private organization instructions.'
        );

        $this->expectException(
            RecordNotFoundException::class
        );

        $service->instructions(
            $orgB,

            $result['version_id']
        );
    }
}
