<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Models\TemporaryUpload;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_upload_files(): void
    {
        Storage::fake('public');

        $this->postJson('/api/uploads', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertUnauthorized();
    }

    public function test_authenticated_user_can_upload_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/uploads', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'url',
                'path',
            ]);

        $path = $response->json('path');

        $response->assertJsonPath('url', '/storage/' . $path);

        $this->assertStringStartsWith(
            'uploads/tmp/',
            $path
        );

        $this->assertStringEndsWith(
            '.webp',
            $path
        );

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );
    }

    public function test_upload_requires_file(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/uploads', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_text_file_cannot_be_uploaded(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/uploads', [
            'file' => UploadedFile::fake()
                ->createWithContent(
                    'document.txt',
                    'This is not an image.'
                ),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_image_larger_than_five_megabytes_is_rejected(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/uploads', [
            'file' => UploadedFile::fake()
                ->image('large.jpg')
                ->size(5121),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_upload_registers_temporary_image_with_owner(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/uploads', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'url',
                'path',
                'upload_token',
                'expires_at',
            ]);

        $path = $response->json('path');
        $token = $response->json('upload_token');

        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            $token
        );

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $path,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'order_id' => null,
            'consumed_at' => null,
        ]);

        $this->assertDatabaseMissing('temporary_uploads', [
            'token_hash' => $token,
        ]);

        $this->assertTrue(Storage::disk('public')->exists($path));
    }

    public function test_guest_can_upload_product_logo(): void
    {
        Storage::fake('public');

        $response = $this->postJson(
            '/api/public/product-logo-upload',
            [
                'file' => UploadedFile::fake()->image('logo.png'),
            ]
        );

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'url',
                'path',
                'upload_token',
                'expires_at',
            ]);

        $path = $response->json('path');
        $token = $response->json('upload_token');

        $this->assertStringEndsWith('.webp', $path);

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $path,
            'user_id' => null,
            'token_hash' => hash('sha256', $token),
            'order_id' => null,
            'consumed_at' => null,
        ]);

        $this->assertTrue(Storage::disk('public')->exists($path));
    }

    public function test_temporary_upload_expires_after_24_hours(): void
    {
        Storage::fake('public');

        config([
            'media.temporary_uploads.ttl_hours' => 24,
        ]);

        $this->freezeSecond();

        $response = $this->postJson(
            '/api/public/product-logo-upload',
            [
                'file' => UploadedFile::fake()->image('logo.png'),
            ]
        );

        $response->assertCreated();

        $upload = TemporaryUpload::query()
            ->where('path', $response->json('path'))
            ->firstOrFail();

        $this->assertTrue(
            $upload->expires_at->equalTo(now()->addHours(24))
        );

        $this->assertFalse($upload->isExpired());
        $this->assertFalse($upload->isConsumed());

        $this->travel(23)->hours();

        $this->assertFalse($upload->isExpired());

        $this->travel(1)->hours();

        $this->assertTrue($upload->isExpired());

        $this->travelBack();
    }

    public function test_each_temporary_upload_has_unique_token(): void
    {
        Storage::fake('public');

        $first = $this->postJson(
            '/api/public/product-logo-upload',
            [
                'file' => UploadedFile::fake()->image('logo.png'),
            ]
        )->assertCreated();

        $second = $this->postJson(
            '/api/public/product-logo-upload',
            [
                'file' => UploadedFile::fake()->image('logo.png'),
            ]
        )->assertCreated();

        $this->assertNotSame(
            $first->json('upload_token'),
            $second->json('upload_token')
        );

        $this->assertNotSame(
            $first->json('path'),
            $second->json('path')
        );

        $this->assertDatabaseCount('temporary_uploads', 2);
    }
}
