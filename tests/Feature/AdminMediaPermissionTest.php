<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminMediaPermissionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/site/media';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function login(array $permissions, string $role = 'admin', bool $active = true): void
    {
        $user = User::factory()->create(['role' => $role]);
        $user->forceFill([
            'permissions' => $permissions,
            'is_active' => $active,
        ])->save();

        Sanctum::actingAs($user);
    }

    private function upload(?string $purpose = null): TestResponse
    {
        $data = ['file' => UploadedFile::fake()->image('photo.png')];

        if ($purpose !== null) {
            $data['purpose'] = $purpose;
        }

        return $this->postJson(self::ENDPOINT, $data);
    }

    private function assertUploadedImage(TestResponse $response, string $folder): void
    {
        $response
            ->assertCreated()
            ->assertJsonPath('type', 'image')
            ->assertJsonPath('mime', 'image/webp');

        $path = $response->json('path');

        $this->assertStringStartsWith($folder . '/', $path);
        $this->assertStringEndsWith('.webp', $path);

        $response->assertJsonPath('url', '/storage/' . $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_product_staff_can_upload_only_product_images(): void
    {
        $this->login(['products.manage']);

        $this->assertUploadedImage($this->upload('product'), 'products');
        $this->upload('category')->assertForbidden();
        $this->upload('site')->assertForbidden();
        $this->upload()->assertForbidden();

        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_category_staff_can_upload_only_category_images(): void
    {
        $this->login(['categories.manage']);

        $this->assertUploadedImage($this->upload('category'), 'categories');
        $this->upload('product')->assertForbidden();
        $this->upload('site')->assertForbidden();
        $this->upload()->assertForbidden();

        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_site_staff_can_upload_site_images_but_not_catalog_images(): void
    {
        $this->login(['site.manage']);

        $this->assertUploadedImage($this->upload(), 'site-media/images');
        $this->assertUploadedImage($this->upload('site'), 'site-media/images');
        $this->upload('category')->assertForbidden();
        $this->upload('product')->assertForbidden();

        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function test_catalog_staff_with_both_permissions_can_upload_both_catalog_types(): void
    {
        $this->login(['products.manage', 'categories.manage']);

        $this->assertUploadedImage($this->upload('category'), 'categories');
        $this->assertUploadedImage($this->upload('product'), 'products');
        $this->upload()->assertForbidden();

        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function test_staff_without_permissions_cannot_upload_media(): void
    {
        $this->login([]);

        foreach ([null, 'site', 'category', 'product'] as $purpose) {
            $this->upload($purpose)->assertForbidden();
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_unrelated_permission_does_not_grant_upload_access(): void
    {
        $this->login(['orders.manage']);

        foreach ([null, 'site', 'category', 'product'] as $purpose) {
            $this->upload($purpose)->assertForbidden();
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_customer_cannot_upload_admin_media_even_with_permission_values(): void
    {
        $this->login(['products.manage', 'categories.manage', 'site.manage'], 'user');

        foreach ([null, 'site', 'category', 'product'] as $purpose) {
            $this->upload($purpose)->assertForbidden();
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_disabled_admin_cannot_upload_media(): void
    {
        $this->login(['products.manage', 'categories.manage', 'site.manage'], 'admin', false);

        foreach ([null, 'site', 'category', 'product'] as $purpose) {
            $this->upload($purpose)->assertForbidden();
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_invalid_purpose_is_rejected_before_storing_a_file(): void
    {
        $this->login(['products.manage', 'categories.manage', 'site.manage']);

        foreach (['invalid', null, ['product']] as $purpose) {
            $this->postJson(self::ENDPOINT, [
                'purpose' => $purpose,
                'file' => UploadedFile::fake()->image('photo.png'),
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('purpose');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_product_permission_does_not_allow_video_uploads(): void
    {
        $this->login(['products.manage']);

        $file = new UploadedFile(
            base_path('tests/Fixtures/sample.mp4'),
            'sample.mp4',
            'video/mp4',
            null,
            true
        );

        $this->postJson(self::ENDPOINT, [
            'purpose' => 'product',
            'file' => $file,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
