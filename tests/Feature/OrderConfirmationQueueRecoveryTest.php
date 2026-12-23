<?php

namespace Tests\Feature;

use App\Mail\ConfirmOrderMail;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class OrderConfirmationQueueRecoveryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // Exercise the real database queue, without sending SMTP email.
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => config('database.default'),
            'queue.connections.database.table' => 'jobs',
            'queue.connections.database.after_commit' => true,
            'queue.connections.broken_confirmation' => [
                'driver' => 'database',
                'connection' => config('database.default'),
                'table' => 'missing_confirmation_jobs',
                'queue' => 'default',
                'retry_after' => 90,
                'after_commit' => true,
            ],
        ]);
    }

    private function order(array $attributes = []): Order
    {
        return Order::create(array_merge([
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_provider' => 'cash_on_delivery',
            'currency' => 'EUR',
            'subtotal_cents' => 2500,
            'shipping_cents' => 0,
            'discount_cents' => 0,
            'total_cents' => 2500,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'email_confirm_token' => Str::random(48),
        ], $attributes));
    }

    public function test_failed_enqueue_preserves_order_and_recovery_queues_only_once(): void
    {
        config(['queue.default' => 'broken_confirmation']);

        $data = $this->orderData($this->createVariant()->id);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $response = $this->postJson('/api/orders', $data, $headers)
            ->assertCreated();

        $order = Order::findOrFail($response->json('order.id'));
        $token = $order->email_confirm_token;

        $this->assertTrue($order->confirmation_email_pending);
        $this->assertNotEmpty($token);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('jobs', 0);

        // A replay must not create another order or enqueue another email.
        $this->postJson('/api/orders', $data, $headers)
            ->assertCreated()
            ->assertJsonPath('order.id', $order->id);

        $this->assertDatabaseCount('orders', 1);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 0')
            ->expectsOutput('Failed: 1')
            ->assertFailed();

        $this->assertTrue($order->fresh()->confirmation_email_pending);

        config(['queue.default' => 'database']);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 1')
            ->expectsOutput('Failed: 0')
            ->assertSuccessful();

        $this->assertFalse($order->fresh()->confirmation_email_pending);
        $this->assertSame($token, $order->fresh()->email_confirm_token);
        $this->assertDatabaseCount('jobs', 1);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 0')
            ->assertSuccessful();

        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_successful_enqueue_is_not_repeated_by_recovery(): void
    {
        $response = $this->postJson('/api/orders', $this->orderData(
            $this->createVariant()->id
        ))->assertCreated();

        $order = Order::findOrFail($response->json('order.id'));

        $this->assertFalse($order->confirmation_email_pending);
        $this->assertDatabaseCount('jobs', 1);

        $this->artisan('orders:recover-confirmation-emails')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_recovery_handles_committed_intent_without_callback(): void
    {
        $order = $this->order(['confirmation_email_pending' => true]);

        $this->assertDatabaseCount('jobs', 0);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 1')
            ->assertSuccessful();

        $this->assertDatabaseCount('jobs', 1);
        $this->assertFalse($order->fresh()->confirmation_email_pending);
    }

    public function test_recovery_ignores_legacy_orders_and_clears_obsolete_intents(): void
    {
        Mail::fake();

        $legacy = $this->order();
        $cancelled = $this->order([
            'status' => 'cancelled',
            'confirmation_email_pending' => true,
        ]);
        $completed = $this->order([
            'status' => 'completed',
            'confirmation_email_pending' => true,
        ]);
        $confirmed = $this->order([
            'email_confirmed_at' => now(),
            'email_confirm_token' => null,
            'confirmation_email_pending' => true,
        ]);
        $missingToken = $this->order([
            'email_confirm_token' => null,
            'confirmation_email_pending' => true,
        ]);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 0')
            ->expectsOutput('Failed: 0')
            ->assertSuccessful();

        Mail::assertNothingQueued();

        foreach ([$legacy, $cancelled, $completed, $confirmed, $missingToken] as $order) {
            $this->assertFalse($order->fresh()->confirmation_email_pending);
        }
    }

    public function test_recovery_continues_after_an_individual_failure(): void
    {
        $blocked = $this->order(['confirmation_email_pending' => true]);
        $available = $this->order(['confirmation_email_pending' => true]);

        Order::updating(static function (Order $order) use ($blocked): void {
            if (
                $order->id === $blocked->id
                && $order->isDirty('confirmation_email_pending')
            ) {
                throw new \RuntimeException('Simulated order update failure.');
            }
        });

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 1')
            ->expectsOutput('Failed: 1')
            ->assertFailed();

        $this->assertTrue($blocked->fresh()->confirmation_email_pending);
        $this->assertFalse($available->fresh()->confirmation_email_pending);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_failed_admin_resend_is_recoverable_with_same_token(): void
    {
        config(['queue.default' => 'broken_confirmation']);

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin, 'sanctum');

        $order = $this->order();
        $token = $order->email_confirm_token;

        $this->postJson("/api/admin/orders/{$order->id}/resend-confirmation")
            ->assertStatus(503);

        $this->assertTrue($order->fresh()->confirmation_email_pending);
        $this->assertDatabaseCount('jobs', 0);

        config(['queue.default' => 'database']);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 1')
            ->assertSuccessful();

        $this->assertFalse($order->fresh()->confirmation_email_pending);
        $this->assertSame($token, $order->fresh()->email_confirm_token);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_email_confirmation_clears_pending_intent(): void
    {
        Mail::fake();

        $order = $this->order(['confirmation_email_pending' => true]);

        $this->assertTrue(app(OrderConfirmationService::class)->confirm(
            $order->id,
            $order->email_confirm_token
        ));

        $this->assertFalse($order->fresh()->confirmation_email_pending);
        $this->assertNotNull($order->fresh()->email_confirmed_at);

        $this->artisan('orders:recover-confirmation-emails')
            ->expectsOutput('Queued: 0')
            ->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_explicit_resend_can_queue_again_after_success(): void
    {
        Mail::fake();

        $order = $this->order(['confirmation_email_pending' => true]);
        $service = app(OrderConfirmationService::class);

        $this->assertTrue($service->queue($order));
        $this->assertFalse($service->queue($order));
        Mail::assertQueued(ConfirmOrderMail::class, 1);

        $this->assertTrue($service->resend($order->id));

        Mail::assertQueued(ConfirmOrderMail::class, 2);
        $this->assertFalse($order->fresh()->confirmation_email_pending);
    }
}
