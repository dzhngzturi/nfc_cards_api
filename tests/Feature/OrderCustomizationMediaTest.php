<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\TemporaryUpload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class OrderCustomizationMediaTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();
    }

    private function uploadLogo(): array
    {
        return $this->postJson(
            '/api/public/product-logo-upload',
            [
                'file' => UploadedFile::fake()
                    ->image('logo.png'),
            ]
        )->assertCreated()->json();
    }

    private function orderWithLogo(array $upload): array
    {
        $variant = $this->createVariant();

        $data = $this->orderData($variant->id);

        $data['items'][0]['customization'] = json_encode([
            'logo_path' => $upload['path'],
            'logo_url' => $upload['url'],
            'logo_upload_token' => $upload['upload_token'],
        ], JSON_THROW_ON_ERROR);

        return $data;
    }

    public function test_order_logos_use_relative_public_paths(): void
    {
        $upload = $this->uploadLogo();

        $variant = $this->createVariant();

        foreach (
            [
                'backLogoPath' => [
                    'url' => 'backLogoUrl',
                    'token' => 'backLogoUploadToken',
                ],
                'logo_path' => [
                    'url' => 'logo_url',
                    'token' => 'logo_upload_token',
                ],
            ] as $pathKey => $keys
        ) {
            $data = $this->orderData($variant->id);

            $data['items'][0]['customization'] = json_encode([
                $pathKey => $upload['path'],
                $keys['url'] => 'http://old-host/storage/'
                    . $upload['path'],
                $keys['token'] => $upload['upload_token'],
            ], JSON_THROW_ON_ERROR);

            $response = $this->postJson(
                '/api/orders',
                $data
            )->assertCreated();

            $order = Order::findOrFail(
                $response->json('order.id')
            );

            $customization = json_decode(
                $order->items()->firstOrFail()->customization,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $path = $customization[$pathKey];

            $this->assertStringStartsWith(
                "orders/{$order->id}/logos/",
                $path
            );

            $this->assertSame(
                '/storage/' . $path,
                $customization[$keys['url']]
            );

            $this->assertArrayNotHasKey(
                $keys['token'],
                $customization
            );

            $this->assertTrue(
                Storage::disk('public')->exists($path)
            );

            $this->assertTrue(
                Storage::disk('public')->exists($upload['path'])
            );

            $this->assertDatabaseHas('temporary_uploads', [
                'path' => $upload['path'],
                'order_id' => $order->id,
            ]);

            $upload = $this->uploadLogo();
        }
    }

    public function test_guest_can_order_with_valid_upload_token(): void
    {
        $upload = $this->uploadLogo();

        $response = $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertCreated();

        $temporary = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail();

        $this->assertTrue($temporary->isConsumed());

        $this->assertEquals(
            $response->json('order.id'),
            $temporary->order_id
        );

        $this->assertNull($temporary->user_id);
    }

    public function test_authenticated_owner_can_use_uploaded_logo(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum');

        $upload = $this->uploadLogo();

        $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertCreated();

        $temporary = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail();

        $this->assertEquals(
            $user->id,
            $temporary->user_id
        );

        $this->assertTrue($temporary->isConsumed());
    }

    public function test_missing_upload_token_is_rejected(): void
    {
        $upload = $this->uploadLogo();

        $data = $this->orderWithLogo($upload);

        $data['items'][0]['customization'] = json_encode([
            'logo_path' => $upload['path'],
            'logo_url' => $upload['url'],
        ], JSON_THROW_ON_ERROR);

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.0.customization'
            );

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_invalid_upload_token_is_rejected(): void
    {
        $upload = $this->uploadLogo();

        $upload['upload_token'] = str_repeat('a', 64);

        $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.0.customization'
            );

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_expired_upload_is_rejected(): void
    {
        $upload = $this->uploadLogo();

        TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.0.customization'
            );

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_another_user_cannot_use_owned_upload(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();

        /** @var User $other */
        $other = User::factory()->create();

        $this->actingAs($owner, 'sanctum');

        $upload = $this->uploadLogo();

        $this->actingAs($other, 'sanctum');

        $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.0.customization'
            );

        $this->assertDatabaseCount('orders', 0);

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $upload['path'],
            'user_id' => $owner->id,
            'order_id' => null,
            'consumed_at' => null,
        ]);
    }

    public function test_consumed_upload_cannot_be_used_in_another_order(): void
    {
        $upload = $this->uploadLogo();

        $data = $this->orderWithLogo($upload);

        $this->postJson('/api/orders', $data)
            ->assertCreated();

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.0.customization'
            );

        $this->assertDatabaseCount('orders', 1);
    }
    public function test_order_replay_with_consumed_upload_returns_existing_order(): void
    {
        $upload = $this->uploadLogo();

        $data = $this->orderWithLogo($upload);

        $headers = [
            'Idempotency-Key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        $first = $this->postJson(
            '/api/orders',
            $data,
            $headers
        )->assertCreated();

        $originalExpiration = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail()
            ->expires_at;

        $this->travel(30)->minutes();

        $second = $this->postJson(
            '/api/orders',
            $data,
            $headers
        )->assertCreated();

        $second->assertJsonPath(
            'order.id',
            $first->json('order.id')
        );

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);

        $this->assertCount(
            1,
            Storage::disk('public')->allFiles('orders')
        );
    }

    public function test_failed_order_rolls_back_upload_consumption_and_files(): void
    {
        $upload = $this->uploadLogo();

        $originalExpiration = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail()
            ->expires_at;

        $data = $this->orderWithLogo($upload);

        $invalidItem = $data['items'][0];

        $invalidItem['customization'] = json_encode([
            'logo_path' => $upload['path'],
            'logo_upload_token' => str_repeat('0', 64),
        ], JSON_THROW_ON_ERROR);

        $data['items'][] = $invalidItem;

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.1.customization'
            );

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $upload['path'],
            'order_id' => null,
            'consumed_at' => null,
        ]);

        $this->assertSame(
            [],
            Storage::disk('public')->allFiles('orders')
        );

        $this->assertTrue(
            Storage::disk('public')->exists($upload['path'])
        );

        $temporary = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail();

        $this->assertEquals(
            $originalExpiration,
            $temporary->expires_at
        );

        $this->travelBack();

        // Retry with only the valid item.
        array_pop($data['items']);

        $this->postJson('/api/orders', $data)
            ->assertCreated();

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_same_upload_can_be_used_in_multiple_items_of_same_order(): void
    {
        $upload = $this->uploadLogo();

        $data = $this->orderWithLogo($upload);

        $data['items'][] = $data['items'][0];

        $response = $this->postJson(
            '/api/orders',
            $data
        )->assertCreated();

        $orderId = $response->json('order.id');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 2);

        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $upload['path'],
            'order_id' => $orderId,
        ]);

        $temporary = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail();

        $this->assertTrue($temporary->isConsumed());

        $this->assertCount(
            2,
            Storage::disk('public')->allFiles(
                "orders/{$orderId}/logos"
            )
        );
    }

    public function test_consumed_upload_expires_after_two_hours(): void
    {
        $upload = $this->uploadLogo();

        $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertCreated();

        $temporary = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail();

        $this->assertNotNull($temporary->consumed_at);

        $this->assertEquals(
            $temporary->consumed_at->copy()->addHours(2),
            $temporary->expires_at
        );
    }

    public function test_consumed_upload_uses_configured_ttl(): void
    {
        config([
            'media.temporary_uploads.consumed_ttl_hours' => 4,
        ]);

        $upload = $this->uploadLogo();

        $this->postJson(
            '/api/orders',
            $this->orderWithLogo($upload)
        )->assertCreated();

        $temporary = TemporaryUpload::query()
            ->where('path', $upload['path'])
            ->firstOrFail();

        $this->assertNotNull($temporary->consumed_at);

        $this->assertEquals(
            $temporary->consumed_at->copy()->addHours(4),
            $temporary->expires_at
        );
    }
}
