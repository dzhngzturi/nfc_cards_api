<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProfileArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Sanctum::actingAs($user);

        return $user;
    }

    private function upload(string $type, array $data)
    {
        return $this->post('/api/profile/' . $type, $data, ['Accept' => 'application/json']);
    }

    public static function mediaTypes(): array
    {
        return [
            'avatar' => ['avatar', 'avatar_url', 'avatar_position', 'avatars'],
            'cover' => ['cover', 'cover_image_url', 'cover_position', 'covers'],
        ];
    }

    public function test_new_profile_has_shared_defaults_and_is_not_recreated(): void
    {
        $user = $this->login(['name' => 'New Customer']);
        $profile = $user->profile()->firstOrFail();

        $this->assertSame('New Customer', $profile->full_name);
        $this->assertSame('new-customer-' . $user->id, $profile->slug);
        $this->assertSame(50.0, $profile->avatar_position);
        $this->assertSame(50.0, $profile->cover_position);
        $this->assertSame('standard', $profile->mode);
        $this->assertTrue($profile->is_public);

        $this->putJson('/api/profile', ['full_name' => 'Changed Name'])
            ->assertOk()
            ->assertJsonPath('id', $profile->id)
            ->assertJsonPath('slug', $profile->slug);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('id', $profile->id)
            ->assertJsonPath('full_name', 'Changed Name');
        $this->assertSame(1, $user->profile()->count());
    }

    public function test_missing_legacy_profile_is_recreated_with_same_defaults(): void
    {
        $user = $this->login(['name' => 'Legacy Customer']);
        $user->profile()->delete();

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('full_name', 'Legacy Customer')
            ->assertJsonPath('slug', 'legacy-customer-' . $user->id)
            ->assertJsonPath('avatar_position', 50)
            ->assertJsonPath('cover_position', 50)
            ->assertJsonPath('mode', 'standard')
            ->assertJsonPath('is_public', true);

        $this->assertSame(1, $user->profile()->count());
    }

    public function test_invalid_update_does_not_create_missing_profile(): void
    {
        $user = $this->login();
        $user->profile()->delete();

        $this->putJson('/api/profile', ['email' => 'invalid-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(0, $user->profile()->count());
    }

    public function test_deleting_images_without_a_profile_does_not_create_it(): void
    {
        $user = $this->login();
        $user->profile()->delete();

        foreach (['avatar', 'cover'] as $type) {
            $this->deleteJson('/api/profile/' . $type)
                ->assertOk()
                ->assertExactJson(['ok' => true, 'profile' => null]);
        }

        $this->assertSame(0, $user->profile()->count());
    }

    public function test_slug_fits_existing_column_for_long_name(): void
    {
        $user = $this->login(['name' => str_repeat('a', 255)]);
        $profile = $user->profile()->firstOrFail();

        $this->assertLessThanOrEqual(255, strlen($profile->slug));
        $this->assertStringEndsWith('-' . $user->id, $profile->slug);
    }

    public function test_only_editable_fields_are_updated_and_positions_are_normalized(): void
    {
        $user = $this->login();
        $profile = $user->profile()->firstOrFail();
        $other = User::factory()->create();
        $otherProfile = $other->profile()->firstOrFail();

        $profile->update([
            'avatar_url' => 'avatars/original.webp',
            'cover_image_url' => 'covers/original.webp',
        ]);

        // The existing frontend sends the whole profile object. Ignore
        // read-only fields while continuing to accept editable fields.
        $this->putJson('/api/profile', [
            'id' => $otherProfile->id,
            'user_id' => $other->id,
            'slug' => 'changed-slug',
            'avatar_url' => 'avatars/changed.webp',
            'cover_image_url' => 'covers/changed.webp',
            'avatar_position' => null,
            'cover_position' => 35.7,
            'is_public' => false,
        ])
            ->assertOk()
            ->assertJsonPath('id', $profile->id)
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('slug', $profile->slug)
            ->assertJsonPath('avatar_url', 'avatars/original.webp')
            ->assertJsonPath('cover_image_url', 'covers/original.webp')
            ->assertJsonPath('avatar_position', 50)
            ->assertJsonPath('cover_position', 36)
            ->assertJsonPath('is_public', false);

        $this->assertSame(50.0, $profile->fresh()->avatar_position);
        $this->assertSame(36.0, $profile->fresh()->cover_position);
        $this->assertTrue($otherProfile->fresh()->is_public);
    }

    public function test_non_jumplink_mode_clears_the_previous_jump_link(): void
    {
        $this->login();

        $this->putJson('/api/profile', [
            'mode' => 'jumplink',
            'jumplink_url' => 'https://example.test/landing',
        ])->assertOk()->assertJsonPath('jumplink_url', 'https://example.test/landing');

        $this->putJson('/api/profile', ['mode' => 'standard'])
            ->assertOk()
            ->assertJsonPath('jumplink_url', null);
    }

    #[DataProvider('mediaTypes')]
    public function test_replacing_an_image_preserves_other_profile_references(
        string $type,
        string $field,
        string $position,
        string $folder
    ): void {
        Storage::fake('public');
        $user = $this->login();
        $other = User::factory()->create();
        $old = $folder . '/shared-image.webp';
        Storage::disk('public')->put($old, 'old');
        $user->profile()->update([$field => $old]);
        $other->profile()->update([$field => 'https://example.test/storage/' . $old]);

        $response = $this->upload($type, [
            $type => UploadedFile::fake()->image('replacement.jpg', 64, 64),
            'position' => 44.6,
        ])->assertOk()->assertJsonPath('profile.' . $position, 45);

        $new = $response->json('profile.' . $field);
        $this->assertNotSame($old, $new);
        $this->assertStringStartsWith($folder . '/', $new);
        $this->assertStringEndsWith('.webp', $new);
        $response->assertJsonPath($field, '/storage/' . $new);
        $this->assertTrue(Storage::disk('public')->exists($old));
        $this->assertTrue(Storage::disk('public')->exists($new));
        $this->assertSame('https://example.test/storage/' . $old, $other->profile()->firstOrFail()->getAttribute($field));

        $this->deleteJson('/api/profile/' . $type)
            ->assertOk()
            ->assertJsonPath('profile.' . $field, null)
            ->assertJsonPath('profile.' . $position, 50);

        $this->assertTrue(Storage::disk('public')->exists($old));
        $this->assertFalse(Storage::disk('public')->exists($new));
    }

    #[DataProvider('mediaTypes')]
    public function test_deleting_image_preserves_references_in_trashed_cms_content(
        string $type,
        string $field,
        string $position,
        string $folder
    ): void {
        Storage::fake('public');
        $user = $this->login();
        $old = $folder . '/shared-cms-image.webp';
        Storage::disk('public')->put($old, 'old');
        $user->profile()->update([$field => $old]);

        $section = SiteSection::create([
            'page_key' => 'home',
            'key' => 'shared-profile-media',
            'type' => 'cards',
            'title' => 'Shared media',
            'content' => ['items' => [['image' => '/storage/' . $folder . '/%73hared-cms-image.webp']]],
        ]);
        $section->delete();

        $this->deleteJson('/api/profile/' . $type)
            ->assertOk()
            ->assertJsonPath('profile.' . $field, null)
            ->assertJsonPath('profile.' . $position, 50);

        $this->assertTrue(Storage::disk('public')->exists($old));
        $this->assertSoftDeleted($section);
    }

    #[DataProvider('mediaTypes')]
    public function test_unsafe_legacy_paths_do_not_trigger_file_deletion(
        string $type,
        string $field,
        string $position,
        string $folder
    ): void {
        Storage::fake('public');
        $user = $this->login();
        Storage::disk('public')->put('products/protected.webp', 'protected');
        Storage::disk('public')->put($folder . '/external.webp', 'protected');

        foreach (
            [
                $folder . '/../products/protected.webp',
                'https://example.test/storage/' . $folder . '/external.webp',
            ] as $unsafe
        ) {
            $user->profile()->update([$field => $unsafe]);
            $this->deleteJson('/api/profile/' . $type)
                ->assertOk()
                ->assertJsonPath('profile.' . $field, null);
        }

        $this->assertTrue(Storage::disk('public')->exists('products/protected.webp'));
        $this->assertTrue(Storage::disk('public')->exists($folder . '/external.webp'));
    }

    #[DataProvider('mediaTypes')]
    public function test_failed_image_save_removes_new_file_and_preserves_old(
        string $type,
        string $field,
        string $position,
        string $folder
    ): void {
        Storage::fake('public');
        $user = $this->login();
        $profile = $user->profile()->firstOrFail();
        $old = $folder . '/previous.webp';
        Storage::disk('public')->put($old, 'old');
        $profile->update([$field => $old]);
        $id = $profile->id;

        Profile::updating(static function (Profile $record) use ($id, $field): void {
            if ($record->id === $id && $record->isDirty($field)) {
                throw new RuntimeException('Simulated profile image update failure.');
            }
        });

        $this->upload($type, [
            $type => UploadedFile::fake()->image('replacement.jpg', 64, 64),
        ])->assertStatus(500);

        $this->assertSame($old, $profile->fresh()->getAttribute($field));
        $this->assertSame([$old], Storage::disk('public')->allFiles($folder));
    }

    #[DataProvider('mediaTypes')]
    public function test_invalid_upload_does_not_create_a_missing_profile_or_file(
        string $type,
        string $field,
        string $position,
        string $folder
    ): void {
        Storage::fake('public');
        $user = $this->login();
        $user->profile()->delete();

        $this->upload($type, [
            $type => UploadedFile::fake()->create('invalid.txt', 10, 'text/plain'),
            'position' => 101,
        ])->assertUnprocessable()->assertJsonValidationErrors([$type, 'position']);

        $this->assertSame(0, $user->profile()->count());
        $this->assertSame([], Storage::disk('public')->allFiles($folder));
    }
}
