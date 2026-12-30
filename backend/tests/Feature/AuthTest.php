<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_can_register(): void
    {
        $response = $this->postJson(
            '/api/v1/auth/register',
            [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
                'organization_name' => 'Test Company',
            ]
        );

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'message',
                'access_token',
                'token_type',
                'expires_in',
                'user',
                'organization',
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
        ]);

        $this->assertDatabaseHas('organizations', [
            'name' => 'Test Company',
        ]);

        $this->assertDatabaseHas('organization_members', [
            'user_id' => User::where(
                'email',
                'test@example.com'
            )->first()->id,
            'status' => 'active',
        ]);
    }

    public function test_user_can_login(): void
    {
        User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'StrongPassword123!',
        ]);

        $response = $this->postJson(
            '/api/v1/auth/login',
            [
                'email' => 'login@example.com',
                'password' => 'StrongPassword123!',
            ]
        );

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'access_token',
                    'token_type',
                    'expires_in',
                ],
            ]);
    }

    public function test_user_cannot_login_with_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'wrong@example.com',
            'password' => 'StrongPassword123!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'wrong@example.com',
            'password' => 'WrongPassword123!',
        ])->assertUnprocessable();
    }

    public function test_authenticated_user_can_access_me_endpoint(): void
    {
        $user = User::factory()->create();

        $token = $this->tokenFor($user);

        $this->withHeader(
            'Authorization',
            'Bearer '.$token
        )
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_theme_is_saved_for_each_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user, 'api');

        $this->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.theme', 'light');

        $this->patchJson('/api/v1/auth/me', ['theme' => 'dark'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'dark');

        $this->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.theme', 'dark');

        $this->assertSame('light', $other->fresh()->theme);

        foreach (['mac-light', 'mac-dark', 'light'] as $theme) {
            $this->patchJson('/api/v1/auth/me', ['theme' => $theme])
                ->assertOk();

            $this->assertSame($theme, $user->fresh()->theme);
        }
    }

    public function test_only_the_theme_can_be_changed_and_only_to_a_known_one(): void
    {
        $user = User::factory()->create(['email' => 'before@example.com']);

        $this->patchJson('/api/v1/auth/me', ['theme' => 'dark'])
            ->assertUnauthorized();

        $this->actingAs($user, 'api');

        $this->patchJson('/api/v1/auth/me', ['theme' => 'pink'])
            ->assertJsonValidationErrors('theme');

        $this->patchJson('/api/v1/auth/me', [])
            ->assertJsonValidationErrors('theme');

        $this->patchJson('/api/v1/auth/me', [
            'theme' => 'dark',
            'email' => 'after@example.com',
        ])->assertOk();

        $this->assertSame('before@example.com', $user->fresh()->email);
    }

    public function test_unauthenticated_user_cannot_access_me(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $token = $this->tokenFor($user);

        $this->withHeader(
            'Authorization',
            'Bearer '.$token
        )
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->forgetAuth();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->withToken('not.a.token')
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_unauthenticated_request_without_accept_header_gets_json_401(): void
    {
        $this->get('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_expired_token_can_be_refreshed(): void
    {
        $oldToken = $this->tokenFor(User::factory()->create());

        $this->travel(2)->hours();

        $this->withToken($oldToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->forgetAuth();

        $newToken = $this->withToken($oldToken)
            ->postJson('/api/v1/auth/refresh')
            ->assertOk()
            ->json('access_token');

        $this->forgetAuth();

        $this->withToken($newToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->forgetAuth();

        $this->withToken($oldToken)
            ->postJson('/api/v1/auth/refresh')
            ->assertUnauthorized();
    }

    public function test_token_cannot_be_refreshed_after_refresh_window(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->travel(15)->days();

        $this->withToken($token)
            ->postJson('/api/v1/auth/refresh')
            ->assertUnauthorized();
    }

    public function test_refresh_requires_a_token(): void
    {
        $this->postJson('/api/v1/auth/refresh')
            ->assertUnauthorized();
    }
}
