<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function login(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_guest_cannot_access_profile(): void
    {
        $this->getJson('/api/profile')->assertUnauthorized();

        $this->putJson('/api/profile', [
            'full_name' => 'Test User',
        ])->assertUnauthorized();
    }

    public function test_user_can_load_own_profile(): void
    {
        $user = $this->login();

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('user_id', $user->id);

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_update_profile(): void
    {
        $user = $this->login();

        $this->putJson('/api/profile', [
            'full_name' => 'Ivan Petrov',
            'job_title' => 'Developer',
            'company' => 'TURITECH',
            'mode' => 'standard',
            'social_links' => [
                'linkedin' => 'https://linkedin.com/in/example',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('full_name', 'Ivan Petrov')
            ->assertJsonPath('company', 'TURITECH');

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'full_name' => 'Ivan Petrov',
        ]);
    }

    public function test_invalid_profile_data_is_rejected(): void
    {
        $this->login();

        $this->putJson('/api/profile', [
            'email' => 'invalid-email',
            'mode' => 'invalid-mode',
            'avatar_position' => 150,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email',
                'mode',
                'avatar_position',
            ]);
    }

    public function test_user_can_upload_avatar(): void
    {
        Storage::fake('public');
        $user = $this->login();

        $response = $this->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()
                ->image('avatar.jpg', 1200, 800),
            'position' => 35,
        ], ['Accept' => 'application/json']);

        $response
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('profile.avatar_position', 35);

        $path = Profile::where('user_id', $user->id)
            ->firstOrFail()
            ->avatar_url;

        $this->assertNotNull($path);

        $response->assertJsonPath('avatar_url', '/storage/' . $path);
        $response->assertJsonPath('profile.avatar_url', $path);

        $this->assertTrue(Storage::disk('public')->exists($path));

        $this->assertStringStartsWith('avatars/', $path);
        $this->assertStringEndsWith('.webp', $path);

        $info = getimagesize(
            Storage::disk('public')->path($path)
        );

        $this->assertNotFalse($info);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(512, $info[0]);
        $this->assertSame(341, $info[1]);
    }

    public function test_user_can_delete_avatar(): void
    {
        Storage::fake('public');
        $user = $this->login();

        $path = UploadedFile::fake()
            ->image('avatar.jpg')
            ->store('avatars', 'public');
        Profile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'full_name' => 'Test User',
                'slug' => 'test-user-' . $user->id,
                'avatar_url' => $path,
            ]
        );

        $user->unsetRelation('profile');

        $this->assertTrue(Storage::disk('public')->exists($path));
        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'avatar_url' => $path,
        ]);
        $this->deleteJson('/api/profile/avatar')
            ->assertOk()
            ->assertJsonPath('profile.avatar_url', null);

        $this->assertFalse(Storage::disk('public')->exists($path));
    }

    public function test_user_can_upload_cover(): void
    {
        Storage::fake('public');
        $user = $this->login();

        $response = $this->post('/api/profile/cover', [
            'cover' => UploadedFile::fake()
                ->image('cover.png', 2400, 1200),
            'position' => 65,
        ], ['Accept' => 'application/json']);

        $response
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('profile.cover_position', 65);

        $path = Profile::where('user_id', $user->id)
            ->firstOrFail()
            ->cover_image_url;

        $this->assertNotNull($path);

        $response->assertJsonPath(
            'cover_image_url',
            '/storage/' . $path
        );

        $response->assertJsonPath(
            'profile.cover_image_url',
            $path
        );

        $this->assertTrue(Storage::disk('public')->exists($path));

        $this->assertStringStartsWith('covers/', $path);
        $this->assertStringEndsWith('.webp', $path);

        $info = getimagesize(
            Storage::disk('public')->path($path)
        );

        $this->assertNotFalse($info);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(1920, $info[0]);
        $this->assertSame(960, $info[1]);
    }

    public function test_uploading_new_avatar_removes_old_image(): void
    {
        Storage::fake('public');
        $this->login();

        $first = $this->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('first.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $oldPath = $first->json('profile.avatar_url');

        $this->assertTrue(Storage::disk('public')->exists($oldPath));
        $second = $this->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('second.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $newPath = $second->json('profile.avatar_url');

        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringEndsWith('.webp', $newPath);

        $this->assertFalse(Storage::disk('public')->exists($oldPath));
        $this->assertTrue(Storage::disk('public')->exists($newPath));
    }

    public function test_uploading_new_cover_removes_old_image(): void
    {
        Storage::fake('public');
        $this->login();

        $first = $this->post('/api/profile/cover', [
            'cover' => UploadedFile::fake()->image('first.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $oldPath = $first->json('profile.cover_image_url');

        $this->assertTrue(Storage::disk('public')->exists($oldPath));
        $second = $this->post('/api/profile/cover', [
            'cover' => UploadedFile::fake()->image('second.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $newPath = $second->json('profile.cover_image_url');

        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringEndsWith('.webp', $newPath);

        $this->assertFalse(Storage::disk('public')->exists($oldPath));
        $this->assertTrue(Storage::disk('public')->exists($newPath));
    }

    public function test_user_can_delete_cover(): void
    {
        Storage::fake('public');
        $user = $this->login();

        $path = UploadedFile::fake()
            ->image('cover.jpg')
            ->store('covers', 'public');
        Profile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'full_name' => 'Test User',
                'slug' => 'test-user-' . $user->id,
                'cover_image_url' => $path,
            ]
        );

        $user->unsetRelation('profile');

        $this->assertTrue(Storage::disk('public')->exists($path));
        $this->deleteJson('/api/profile/cover')
            ->assertOk()
            ->assertJsonPath('profile.cover_image_url', null);

        $this->assertFalse(Storage::disk('public')->exists($path));
    }


    public function test_user_cannot_modify_another_users_profile(): void
    {
        $owner = User::factory()->create();

        // Профилът вече е създаден автоматично от User модела.
        Profile::updateOrCreate(
            ['user_id' => $owner->id],
            [
                'full_name' => 'Original Owner',
                'slug' => 'original-owner-' . $owner->id,
            ]
        );

        $user = $this->login();

        $this->putJson('/api/profile', [
            'full_name' => 'Different User',
        ])
            ->assertOk()
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('full_name', 'Different User');

        // Чуждият профил трябва да остане непроменен.
        $this->assertDatabaseHas('profiles', [
            'user_id' => $owner->id,
            'full_name' => 'Original Owner',
        ]);

        // Всеки потребител трябва да има точно един профил.
        $this->assertDatabaseCount('profiles', 2);
    }
}
