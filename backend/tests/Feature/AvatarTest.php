<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/me/avatar';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
    }

    private function upload(UploadedFile $file)
    {
        return $this->post(self::URL, ['avatar' => $file], ['Accept' => 'application/json']);
    }

    public function test_a_photo_is_saved_shown_replaced_and_removed(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user, 'api');

        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.avatar', null);

        $first = $this->upload(UploadedFile::fake()->image('me.jpg', 256, 256))
            ->assertOk()
            ->json('data.avatar');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.jpg$/', $first);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.avatar', $first);
        $this->assertNull($other->fresh()->avatar);

        $second = $this->upload(UploadedFile::fake()->image('me.png', 256, 256))
            ->assertOk()
            ->json('data.avatar');

        Storage::assertMissing("avatars/{$first}");
        Storage::assertExists("avatars/{$second}");

        $this->deleteJson(self::URL)->assertOk()->assertJsonPath('data.avatar', null);

        $this->assertNull($user->fresh()->avatar);
        Storage::assertMissing("avatars/{$second}");

        // Nothing left to remove.
        $this->deleteJson(self::URL)->assertOk();
    }

    public function test_a_photo_is_shown_without_a_token(): void
    {
        $user = User::factory()->create();

        $name = $this->actingAs($user, 'api')
            ->upload(UploadedFile::fake()->image('me.png', 10, 10))
            ->json('data.avatar');

        auth('api')->forgetUser();

        $this->get("/api/v1/avatars/{$name}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->getJson('/api/v1/avatars/'.str_repeat('a', 40).'.png')->assertNotFound();
        $this->getJson('/api/v1/avatars/..%2F..%2F.env')->assertNotFound();
    }

    public function test_only_small_images_are_accepted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'api');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        foreach ([
            UploadedFile::fake()->createWithContent('me.svg', $svg),
            // Not an image, whatever its name says.
            UploadedFile::fake()->createWithContent('me.jpg', '<?php echo 1;'),
            UploadedFile::fake()->image('me.jpg', 1025, 10),
            UploadedFile::fake()->image('me.jpg', 10, 10)->size(1025),
        ] as $file) {
            $this->upload($file)->assertJsonValidationErrors('avatar');
        }

        $this->postJson(self::URL)->assertJsonValidationErrors('avatar');

        $this->assertNull($user->fresh()->avatar);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_a_photo_that_cannot_be_saved_leaves_no_file(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        User::saving(fn () => throw new RuntimeException('No database.'));

        $this->upload(UploadedFile::fake()->image('me.jpg', 10, 10))
            ->assertServerError();

        $this->assertSame([], Storage::allFiles());
    }

    public function test_changing_a_photo_needs_a_login(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
        $this->deleteJson(self::URL)->assertUnauthorized();
    }
}
