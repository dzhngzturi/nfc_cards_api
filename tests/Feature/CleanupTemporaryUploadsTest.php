<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\TemporaryUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class CleanupTemporaryUploadsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    private const COMMAND = 'media:cleanup-temporary-uploads';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();

        config([
            'media.temporary_uploads.ttl_hours' => 24,
            'media.temporary_uploads.consumed_ttl_hours' => 2,
        ]);

        $this->freezeSecond();
    }

    private function uploadLogo(): array
    {
        return $this->postJson(
            '/api/public/product-logo-upload',
            [
                'file' => UploadedFile::fake()->image('logo.png'),
            ]
        )->assertCreated()->json();
    }

    private function createOrderWithLogo(array $upload): Order
    {
        $variant = $this->createVariant();

        $data = $this->orderData($variant->id);

        $data['items'][0]['customization'] = json_encode([
            'logo_path' => $upload['path'],
            'logo_url' => $upload['url'],
            'logo_upload_token' => $upload['upload_token'],
        ], JSON_THROW_ON_ERROR);

        $response = $this->postJson(
            '/api/orders',
            $data
        )->assertCreated();

        return Order::findOrFail(
            $response->json('order.id')
        );
    }

    private function assertUploadRemoved(string $path): void
    {
        $this->assertFalse(
            Storage::disk('public')->exists($path)
        );

        $this->assertDatabaseMissing('temporary_uploads', [
            'path' => $path,
        ]);
    }

    private function assertUploadPreserved(string $path): void
    {
        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $path,
        ]);
    }

    public function test_expired_unused_upload_is_deleted(): void
    {
        $upload = $this->uploadLogo();

        $this->travel(24)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 1')
            ->assertExitCode(0);

        $this->assertUploadRemoved($upload['path']);
    }

    public function test_unexpired_unused_upload_is_preserved(): void
    {
        $upload = $this->uploadLogo();

        $this->travel(23)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 0')
            ->assertExitCode(0);

        $this->assertUploadPreserved($upload['path']);
    }

    public function test_consumed_upload_is_deleted_after_two_hours(): void
    {
        $upload = $this->uploadLogo();

        $this->createOrderWithLogo($upload);

        $this->travel(2)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 1')
            ->assertExitCode(0);

        $this->assertUploadRemoved($upload['path']);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_consumed_upload_is_preserved_before_expiration(): void
    {
        $upload = $this->uploadLogo();

        $this->createOrderWithLogo($upload);

        $this->travel(119)->minutes();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 0')
            ->assertExitCode(0);

        $this->assertUploadPreserved($upload['path']);
    }

    public function test_permanent_order_logo_is_preserved(): void
    {
        $upload = $this->uploadLogo();

        $order = $this->createOrderWithLogo($upload);

        $customization = json_decode(
            $order->items()->firstOrFail()->customization,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $permanentPath = $customization['logo_path'];

        $this->assertStringStartsWith(
            "orders/{$order->id}/logos/",
            $permanentPath
        );

        $this->assertTrue(
            Storage::disk('public')->exists($permanentPath)
        );

        $this->travel(2)->hours();

        $this->artisan(self::COMMAND)
            ->assertExitCode(0);

        $this->assertUploadRemoved($upload['path']);

        $this->assertTrue(
            Storage::disk('public')->exists($permanentPath)
        );

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_expired_record_is_deleted_when_file_is_missing(): void
    {
        $upload = $this->uploadLogo();

        Storage::disk('public')->delete($upload['path']);

        $this->travel(24)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 1')
            ->assertExitCode(0);

        $this->assertUploadRemoved($upload['path']);
    }

    public function test_unsafe_paths_are_not_deleted(): void
    {
        $paths = [
            'orders/1/logos/permanent.webp',
            'avatars/avatar.webp',
            'covers/cover.webp',
            'site-media/images/site.webp',
            'categories/category.webp',
            'products/product.webp',
            'uploads/tmp/../protected.webp',
        ];

        foreach ($paths as $path) {
            Storage::disk('public')->put(
                $path,
                'protected content'
            );

            TemporaryUpload::create([
                'token_hash' => hash(
                    'sha256',
                    random_bytes(32)
                ),
                'path' => $path,
                'expires_at' => now()->subHour(),
            ]);
        }

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 0')
            ->expectsOutput('Failed: 7')
            ->assertExitCode(1);

        foreach ($paths as $path) {
            $this->assertUploadPreserved($path);
        }
    }

    public function test_unregistered_temporary_file_is_preserved(): void
    {
        $path = 'uploads/tmp/unregistered.webp';

        Storage::disk('public')->put(
            $path,
            'unregistered file'
        );

        $this->travel(48)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 0')
            ->assertExitCode(0);

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );

        $this->assertDatabaseCount('temporary_uploads', 0);
    }

    public function test_record_is_preserved_when_file_deletion_fails(): void
    {
        $upload = $this->uploadLogo();

        $this->travel(24)->hours();

        $disk = \Mockery::mock(
            Storage::disk('public')
        );

        $disk->shouldReceive('exists')
            ->with($upload['path'])
            ->andReturn(true);

        $disk->shouldReceive('delete')
            ->with($upload['path'])
            ->once()
            ->andReturn(false);

        Storage::shouldReceive('disk')
            ->with('public')
            ->andReturn($disk);

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 0')
            ->expectsOutput('Failed: 1')
            ->assertExitCode(1);

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $upload['path'],
        ]);
    }

    public function test_cleanup_can_be_executed_multiple_times(): void
    {
        $upload = $this->uploadLogo();

        $this->travel(24)->hours();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 1')
            ->assertExitCode(0);

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted: 0')
            ->expectsOutput('Failed: 0')
            ->assertExitCode(0);

        $this->assertUploadRemoved($upload['path']);
    }
}
