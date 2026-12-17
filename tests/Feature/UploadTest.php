<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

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
}
