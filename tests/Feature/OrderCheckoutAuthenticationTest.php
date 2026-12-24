<?php

namespace Tests\Feature;

use App\Mail\ConfirmOrderMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class OrderCheckoutAuthenticationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_invalid_bearer_token_does_not_create_guest_order(): void
    {
        $variant = $this->createVariant();

        $this->postJson('/api/orders', $this->orderData($variant->id), [
            'Authorization' => 'Bearer invalid-token',
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingQueued();
    }

    public function test_revoked_token_does_not_create_guest_order_at_checkout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('checkout')->plainTextToken;
        $user->tokens()->delete();
        $variant = $this->createVariant();

        $this->postJson('/api/orders', $this->orderData($variant->id), [
            'Authorization' => 'Bearer ' . $token,
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingQueued();
    }

    public function test_valid_bearer_token_keeps_order_owned_on_retry(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('checkout')->plainTextToken;
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Idempotency-Key' => (string) Str::uuid(),
        ];
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);

        $first = $this->postJson('/api/orders', $data, $headers)
            ->assertCreated()
            ->assertJsonPath('order.guest_token', null);

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated()
            ->assertJsonPath('order.id', $first->json('order.id'));

        $this->assertDatabaseHas('orders', [
            'id' => $first->json('order.id'),
            'user_id' => $user->id,
            'guest_token' => null,
        ]);
        $this->assertDatabaseCount('orders', 1);
        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }

    public function test_guest_without_bearer_token_can_still_order_and_retry(): void
    {
        $variant = $this->createVariant();
        $data = $this->orderData($variant->id);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $first = $this->postJson('/api/orders', $data, $headers)->assertCreated();
        $this->assertNotEmpty($first->json('order.guest_token'));

        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated()
            ->assertJsonPath('order.id', $first->json('order.id'))
            ->assertJsonPath('order.guest_token', $first->json('order.guest_token'));

        $this->assertDatabaseHas('orders', [
            'id' => $first->json('order.id'),
            'user_id' => null,
        ]);
        $this->assertDatabaseCount('orders', 1);
        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }
}
