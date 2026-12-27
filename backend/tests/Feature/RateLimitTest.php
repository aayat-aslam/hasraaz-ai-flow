<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const LIMITS = ['runs' => 30, 'keys' => 10, 'streams' => 20];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $organization = app(OrganizationService::class)
            ->createForUser($user, 'Limited Company');

        $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $organization->id);
    }

    // Requests count even when nothing is found, so no data is needed.
    private function send(string $action): TestResponse
    {
        $id = (string) Str::uuid();

        return match ($action) {
            'runs' => $this->postJson("/api/v1/workflows/{$id}/executions"),
            'keys' => $this->putJson(
                "/api/v1/ai/credentials/{$id}/rotate",
                ['api_key' => 'fake-key-12345']
            ),
            'streams' => $this->getJson("/api/v1/executions/{$id}/ai-stream"),
        };
    }

    public static function actions(): array
    {
        return array_map(
            fn (string $action) => [$action],
            array_combine(array_keys(self::LIMITS), array_keys(self::LIMITS))
        );
    }

    #[DataProvider('actions')]
    public function test_reaching_one_limit_leaves_the_others_alone(
        string $action
    ): void {
        for ($i = 0; $i < self::LIMITS[$action]; $i++) {
            $this->send($action)->assertNotFound();
        }

        $this->send($action)->assertTooManyRequests();

        foreach (array_diff(array_keys(self::LIMITS), [$action]) as $other) {
            $this->send($other)->assertNotFound();
        }
    }

    public function test_adding_and_rotating_keys_share_a_limit(): void
    {
        for ($i = 0; $i < self::LIMITS['keys']; $i++) {
            $this->send('keys')->assertNotFound();
        }

        $this->postJson('/api/v1/ai/credentials', [
            'provider' => 'openai',
            'name' => 'Main key',
            'api_key' => 'fake-key-12345',
        ])->assertTooManyRequests();
    }
}
