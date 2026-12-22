<?php

namespace Tests\Feature;

use App\Mail\ConfirmOrderMail;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Support\CreatesOrderFixtures;


class OrderTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    public function test_guest_can_create_order(): void
    {
        $variant = $this->createVariant();

        $response = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        );

        $response->assertCreated()
            ->assertJsonPath('order.total_cents', 5000)
            ->assertJsonPath('order.currency', 'EUR')
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.payment_status', 'unpaid');

        $this->assertNotEmpty(
            $response->json('order.guest_token')
        );

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order.id'),
            'total_cents' => 5000,
            'currency' => 'EUR',
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $response->json('order.id'),
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price_cents' => 2500,
            'line_total_cents' => 5000,
        ]);
    }

    public function test_inactive_product_cannot_be_ordered(): void
    {
        $variant = $this->createVariant(false);

        $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_inactive_variant_cannot_be_ordered(): void
    {
        $variant = $this->createVariant(true, false);

        $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_only_eur_is_accepted(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);
        $data['currency'] = 'USD';

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_guest_needs_correct_token_to_view_order(): void
    {
        $variant = $this->createVariant();

        $created = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $orderId = $created->json('order.id');
        $token = $created->json('order.guest_token');

        $this->getJson("/api/orders/{$orderId}")
            ->assertForbidden();

        $this->withHeader('X-Guest-Token', 'wrong-token')
            ->getJson("/api/orders/{$orderId}")
            ->assertForbidden();

        $this->withHeader('X-Guest-Token', $token)
            ->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('order.id', $orderId);
    }


    public function test_order_email_can_be_confirmed_once(): void
    {
        Mail::fake();

        $variant = $this->createVariant();

        $created = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $order = Order::findOrFail(
            $created->json('order.id')
        );

        $token = $order->email_confirm_token;

        $this->assertNotEmpty($token);
        $this->assertNull($order->email_confirmed_at);

        $this->getJson('/api/orders/confirm?' . http_build_query([
            'order_id' => $order->id,
            'token' => 'invalid-token',
        ]))->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Линкът за потвърждение е невалиден или вече е използван.'
            );

        $order->refresh();

        $this->assertNull($order->email_confirmed_at);
        $this->assertSame($token, $order->email_confirm_token);

        $this->getJson('/api/orders/confirm?' . http_build_query([
            'order_id' => $order->id,
            'token' => $token,
        ]))->assertOk()
            ->assertJsonPath('ok', true);

        $order->refresh();

        $this->assertNotNull($order->email_confirmed_at);
        $this->assertNull($order->email_confirm_token);
        $this->assertSame('pending', $order->status);
        $this->assertSame('unpaid', $order->payment_status);

        $confirmedAt = $order->email_confirmed_at;

        $this->travel(1)->minutes();

        $this->getJson('/api/orders/confirm?' . http_build_query([
            'order_id' => $order->id,
            'token' => $token,
        ]))->assertUnprocessable();

        $order->refresh();

        $this->assertEquals(
            $confirmedAt,
            $order->email_confirmed_at
        );

        $this->assertNull($order->email_confirm_token);
        $this->assertSame('pending', $order->status);
        $this->assertSame('unpaid', $order->payment_status);

        $this->travelBack();
    }


    public function test_confirmation_token_cannot_confirm_another_order(): void
    {
        Mail::fake();

        $variant = $this->createVariant();

        $first = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $second = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $firstOrder = Order::findOrFail(
            $first->json('order.id')
        );

        $secondOrder = Order::findOrFail(
            $second->json('order.id')
        );

        $firstToken = $firstOrder->email_confirm_token;
        $secondToken = $secondOrder->email_confirm_token;

        $this->assertNotEmpty($firstToken);
        $this->assertNotEmpty($secondToken);
        $this->assertNotSame($firstToken, $secondToken);

        $this->getJson('/api/orders/confirm?' . http_build_query([
            'order_id' => $secondOrder->id,
            'token' => $firstToken,
        ]))->assertUnprocessable();

        $firstOrder->refresh();
        $secondOrder->refresh();

        $this->assertNull($firstOrder->email_confirmed_at);
        $this->assertNull($secondOrder->email_confirmed_at);

        $this->assertSame(
            $firstToken,
            $firstOrder->email_confirm_token
        );

        $this->assertSame(
            $secondToken,
            $secondOrder->email_confirm_token
        );
    }


    public function test_invalid_quantity_is_rejected(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);
        $data['items'][0]['quantity'] = 0;

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_authenticated_user_cannot_view_another_users_order(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();

        /** @var User $other */
        $other = User::factory()->create();

        $variant = $this->createVariant();

        $this->actingAs($owner, 'sanctum');

        $created = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $orderId = $created->json('order.id');

        $this->actingAs($other, 'sanctum');

        $this->getJson("/api/orders/{$orderId}")
            ->assertForbidden();
    }

    public function test_authenticated_user_can_view_own_order(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $variant = $this->createVariant();

        $this->actingAs($user, 'sanctum');

        $created = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $orderId = $created->json('order.id');

        $this->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('order.id', $orderId);
    }


    public function test_order_confirmation_email_is_queued(): void
    {
        Mail::fake();

        config([
            'app.frontend_url' => 'https://frontend.example.test',
        ]);

        $variant = $this->createVariant();

        $response = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $order = Order::findOrFail(
            $response->json('order.id')
        );

        $this->assertNotEmpty($order->email_confirm_token);

        $expectedUrl = 'https://frontend.example.test/order-confirm?'
            . http_build_query([
                'order_id' => $order->id,
                'token' => $order->email_confirm_token,
            ]);

        Mail::assertQueued(
            ConfirmOrderMail::class,
            function (ConfirmOrderMail $mail) use (
                $order,
                $expectedUrl
            ) {
                return $mail->order->id === $order->id
                    && $mail->hasTo($order->customer_email)
                    && $mail->confirmUrl === $expectedUrl;
            }
        );

        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }



    public function test_guest_can_order_product_without_variants(): void
    {
        Mail::fake();

        $product = Product::create([
            'name' => 'Google Reviews NFC стойка',
            'slug' => 'google-reviews-nfc-stand',
            'description' => 'NFC стойка за отзиви',
            'price_cents' => 2000,
            'type' => 'single_card',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'currency' => 'EUR',
            'payment_method' => 'cash_on_delivery',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('order.total_cents', 4000);

        $this->assertDatabaseHas('order_items', [
            'product_id' => $product->id,
            'product_variant_id' => null,
            'quantity' => 2,
            'unit_price_cents' => 2000,
            'line_total_cents' => 4000,
        ]);
    }

    public function test_product_with_variants_requires_variant_selection(): void
    {
        $variant = $this->createVariant();

        $data = $this->orderData($variant->id);
        $data['items'][0] = [
            'product_id' => $variant->product_id,
            'quantity' => 2,
        ];

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.product_variant_id',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }


    public function test_product_with_only_inactive_variants_cannot_be_ordered(): void
    {
        $variant = $this->createVariant(true, false);

        $data = $this->orderData($variant->id);

        $data['items'][0] = [
            'product_id' => $variant->product_id,
            'quantity' => 2,
        ];


        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.product_id' => 'This product has no available variants.',
            ]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }


    public function test_variant_must_belong_to_selected_product(): void
    {
        $variant = $this->createVariant();

        $otherProduct = Product::create([
            'name' => 'Google Reviews NFC стойка',
            'slug' => 'google-reviews-nfc-stand',
            'price_cents' => 2000,
            'type' => 'single_card',
            'is_active' => true,
        ]);

        $data = $this->orderData($variant->id);
        $data['items'][0]['product_id'] = $otherProduct->id;

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.product_variant_id',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_inactive_product_without_variants_cannot_be_ordered(): void
    {
        $product = Product::create([
            'name' => 'Inactive Google Reviews Stand',
            'slug' => 'inactive-google-reviews-stand',
            'price_cents' => 2000,
            'type' => 'single_card',
            'is_active' => false,
        ]);

        $data = [
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'currency' => 'EUR',
            'payment_method' => 'cash_on_delivery',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ];

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.product_id',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_cancelled_order_email_cannot_be_confirmed(): void
    {
        $this->assertFinalizedOrderCannotBeConfirmed('cancelled');
    }

    public function test_completed_order_email_cannot_be_confirmed(): void
    {
        $this->assertFinalizedOrderCannotBeConfirmed('completed');
    }

    private function assertFinalizedOrderCannotBeConfirmed(string $status): void
    {
        Mail::fake();

        $variant = $this->createVariant();

        $created = $this->postJson(
            '/api/orders',
            $this->orderData($variant->id)
        )->assertCreated();

        $order = Order::findOrFail(
            $created->json('order.id')
        );

        $token = $order->email_confirm_token;

        $this->assertNotEmpty($token);

        $order->update([
            'status' => $status,
            'payment_status' => $status === 'completed'
                ? 'paid'
                : 'unpaid',
            'paid_at' => $status === 'completed' ? now() : null,
        ]);

        $this->getJson('/api/orders/confirm?' . http_build_query([
            'order_id' => $order->id,
            'token' => $token,
        ]))->assertUnprocessable();

        $order->refresh();

        $this->assertSame($status, $order->status);
        $this->assertNull($order->email_confirmed_at);
        $this->assertSame($token, $order->email_confirm_token);
    }
}
