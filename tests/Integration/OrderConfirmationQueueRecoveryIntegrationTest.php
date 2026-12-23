<?php

namespace Tests\Integration;

use App\Models\Order;
use App\Services\Orders\OrderConfirmationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderConfirmationQueueRecoveryIntegrationTest extends IntegrationTestCase
{
    public function test_pending_intent_and_database_queue_write_are_atomic_on_mariadb(): void
    {
        $queue = 'confirmation-test-' . Str::uuid();

        config([
            'queue.default' => 'confirmation_test_broken',
            'queue.connections.confirmation_test_broken' => [
                'driver' => 'database',
                'connection' => 'mysql',
                'table' => 'missing_confirmation_jobs',
                'queue' => $queue,
                'retry_after' => 90,
                'after_commit' => true,
            ],
            'queue.connections.confirmation_test' => [
                'driver' => 'database',
                'connection' => 'mysql',
                'table' => 'jobs',
                'queue' => $queue,
                'retry_after' => 90,
                'after_commit' => true,
            ],
        ]);

        DB::beginTransaction();

        try {
            $order = Order::create([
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
                'confirmation_email_pending' => true,
            ]);

            $service = app(OrderConfirmationService::class);

            try {
                $service->queue($order);
                $this->fail('Enqueue to a missing table must fail.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('missing_confirmation_jobs', $e->getMessage());
            }

            $this->assertTrue($order->fresh()->confirmation_email_pending);
            $this->assertSame(0, DB::table('jobs')->where('queue', $queue)->count());

            config(['queue.default' => 'confirmation_test']);

            // A job must be inserted inside the transaction, not deferred.
            $this->assertTrue($service->queue($order));
            $this->assertFalse($order->fresh()->confirmation_email_pending);
            $this->assertSame(1, DB::table('jobs')->where('queue', $queue)->count());

            // A stale model from before recovery must not cause another job.
            $this->assertFalse($service->queue($order));
            $this->assertSame(1, DB::table('jobs')->where('queue', $queue)->count());
        } finally {
            DB::rollBack();
        }

        $this->assertSame(0, DB::table('jobs')->where('queue', $queue)->count());
    }
}
