<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;


class AdminSiteMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_upload_site_media(): void
    {
        Storage::fake('public');

        $this->postJson('/api/admin/site/media', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertUnauthorized();
    }

    public function test_regular_user_cannot_upload_site_media(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'user'])
        );

        $this->postJson('/api/admin/site/media', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertForbidden();
    }

    public function test_admin_can_upload_site_image(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $response = $this->postJson('/api/admin/site/media', [
            'file' => UploadedFile::fake()->image('banner.jpg'),
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'url',
                'path',
                'type',
                'mime',
            ])
            ->assertJsonPath('type', 'image')
            ->assertJsonPath('mime', 'image/webp');

        $path = $response->json('path');

        $response->assertJsonPath('url', '/storage/' . $path);

        $this->assertStringStartsWith(
            'site-media/images/',
            $path
        );

        $this->assertStringEndsWith('.webp', $path);

        $this->assertSame(
            IMAGETYPE_WEBP,
            getimagesize(
                Storage::disk('public')->path($path)
            )[2]
        );
    }

    public function test_admin_upload_requires_file(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $this->postJson('/api/admin/site/media', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_admin_cannot_upload_text_file(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $this->postJson('/api/admin/site/media', [
            'file' => UploadedFile::fake()->createWithContent(
                'document.txt',
                'Invalid media content'
            ),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_admin_cannot_upload_oversized_image(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $this->postJson('/api/admin/site/media', [
            'file' => UploadedFile::fake()
                ->image('large.jpg')
                ->size(51201),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }


    public function test_admin_can_upload_real_mp4_video(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $file = new UploadedFile(
            base_path('tests/Fixtures/sample.mp4'),
            'sample.mp4',
            'video/mp4',
            null,
            true
        );

        $response = $this->postJson('/api/admin/site/media', [
            'file' => $file,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('type', 'video')
            ->assertJsonPath('mime', 'video/mp4')
            ->assertJsonStructure([
                'url',
                'path',
                'type',
                'mime',
            ]);

        $path = $response->json('path');

        $response->assertJsonPath('url', '/storage/' . $path);

        $this->assertStringStartsWith(
            'site-media/videos/',
            $path
        );

        $this->assertStringEndsWith('.mp4', $path);

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );
    }

    public function test_admin_can_upload_real_webm_video(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $file = new UploadedFile(
            base_path('tests/Fixtures/sample.webm'),
            'sample.webm',
            'video/webm',
            null,
            true
        );

        $response = $this->postJson('/api/admin/site/media', [
            'file' => $file,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('type', 'video')
            ->assertJsonPath('mime', 'video/webm')
            ->assertJsonStructure([
                'url',
                'path',
                'type',
                'mime',
            ]);

        $path = $response->json('path');

        $response->assertJsonPath('url', '/storage/' . $path);

        $this->assertStringStartsWith(
            'site-media/videos/',
            $path
        );

        $this->assertStringEndsWith('.webm', $path);

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );
    }


    public function test_admin_can_upload_product_image(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $response = $this->postJson('/api/admin/site/media', [
            'purpose' => 'product',
            'file' => UploadedFile::fake()->image('card.jpg'),
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('type', 'image')
            ->assertJsonPath('mime', 'image/webp');

        $path = $response->json('path');

        $response->assertJsonPath('url', '/storage/' . $path);

        $this->assertStringStartsWith('products/', $path);

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );
    }

    public function test_admin_can_upload_category_image(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $response = $this->postJson('/api/admin/site/media', [
            'purpose' => 'category',
            'file' => UploadedFile::fake()->image('category.png'),
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('type', 'image');

        $path = $response->json('path');

        $response->assertJsonPath('url', '/storage/' . $path);

        $this->assertStringStartsWith('categories/', $path);

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );
    }

    public function test_admin_cannot_upload_product_image_over_5mb(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $this->postJson('/api/admin/site/media', [
            'purpose' => 'product',
            'file' => UploadedFile::fake()
                ->image('large.jpg')
                ->size(5121),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_admin_cannot_upload_video_as_product_image(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $file = new UploadedFile(
            base_path('tests/Fixtures/sample.mp4'),
            'sample.mp4',
            'video/mp4',
            null,
            true
        );

        $this->postJson('/api/admin/site/media', [
            'purpose' => 'product',
            'file' => $file,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_admin_cannot_upload_with_invalid_purpose(): void
    {
        Storage::fake('public');

        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );

        $this->postJson('/api/admin/site/media', [
            'purpose' => 'invalid',
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('purpose');
    }
}
