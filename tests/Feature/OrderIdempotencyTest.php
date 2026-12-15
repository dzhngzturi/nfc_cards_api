<?php

namespace Tests\Feature;

use App\Mail\ConfirmOrderMail;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class OrderIdempotencyTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_same_key_returns_existing_order(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $first = $this->postJson(
            '/api/orders',
            $data,
            $headers
        )->assertCreated();

        $second = $this->postJson(
            '/api/orders',
            $data,
            $headers
        )->assertCreated();

        $second->assertJsonPath(
            'order.id',
            $first->json('order.id')
        );

        $second->assertJsonPath(
            'order.guest_token',
            $first->json('order.guest_token')
        );

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);

        $order = Order::findOrFail(
            $first->json('order.id')
        );

        $this->assertSame(
            $headers['Idempotency-Key'],
            $order->idempotency_key
        );

        $this->assertSame(
            64,
            strlen($order->request_hash)
        );

        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }

    public function test_same_key_rejects_changed_quantity(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $data['items'][0]['quantity'] = 3;

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);

        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }

    public function test_same_key_rejects_changed_product(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $data['items'][0]['product_variant_id'] =
            $variant->id + 1000;

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_same_key_rejects_changed_customization(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $data['items'][0]['customization'] = json_encode([
            'personName' => 'Another Customer',
        ]);

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_same_key_rejects_changed_payment_method(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $data['payment_method'] = 'bank_transfer';

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_different_keys_create_separate_orders(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $first = $this->postJson('/api/orders', $data, [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated();

        $second = $this->postJson('/api/orders', $data, [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertNotSame(
            $first->json('order.id'),
            $second->json('order.id')
        );

        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('order_items', 2);

        Mail::assertQueued(ConfirmOrderMail::class, 2);
    }

    public function test_invalid_key_is_rejected(): void
    {
        $variant = $this->createVariant();

        $this->postJson(
            '/api/orders',
            $this->orderData($variant->id),
            ['Idempotency-Key' => 'invalid-key']
        )->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('orders', 0);

        Mail::assertNothingQueued();
    }

    public function test_replay_preserves_original_price(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $first = $this->postJson(
            '/api/orders',
            $data,
            $headers
        )->assertCreated()
            ->assertJsonPath('order.total_cents', 5000);

        $variant->update([
            'price_cents' => 4000,
        ]);

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated()
            ->assertJsonPath(
                'order.id',
                $first->json('order.id')
            )
            ->assertJsonPath('order.total_cents', 5000);

        $this->assertDatabaseCount('orders', 1);

        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }

    public function test_another_user_cannot_reuse_key(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();

        /** @var User $other */
        $other = User::factory()->create();

        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->actingAs($owner, 'sanctum');

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $this->actingAs($other, 'sanctum');

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_guest_cannot_reuse_authenticated_order_key(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->actingAs($owner, 'sanctum');

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_guest_key_rejects_changed_customer(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $headers = [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $data['customer_email'] = 'other@example.com';

        $this->postJson('/api/orders', $data, $headers)
            ->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_idempotency_fields_are_hidden(): void
    {
        $variant = $this->createVariant();

        $response = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id),
            ['Idempotency-Key' => (string) Str::uuid()]
        )->assertCreated();

        $response->assertJsonMissingPath(
            'order.idempotency_key'
        );

        $response->assertJsonMissingPath(
            'order.request_hash'
        );

        $orderId = $response->json('order.id');
        $guestToken = $response->json('order.guest_token');

        $this->getJson("/api/orders/{$orderId}", [
            'X-Guest-Token' => $guestToken,
        ])->assertOk()
            ->assertJsonMissingPath('order.idempotency_key')
            ->assertJsonMissingPath('order.request_hash');
    }
}
