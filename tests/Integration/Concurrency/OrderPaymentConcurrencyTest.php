<?php

declare(strict_types=1);

namespace Tests\Integration\Concurrency;

use Tests\Integration\Support\OrderConcurrencyTestCase;

final class OrderPaymentConcurrencyTest extends OrderConcurrencyTestCase
{
    public function test_only_one_admin_can_record_payment(): void
    {
        $firstAdmin = $this->createTestAdmin();
        $secondAdmin = $this->createTestAdmin();

        $order = $this->createTestOrder();

        $order->update([
            'status' => 'shipped',
            'payment_provider' => 'cash_on_delivery',
        ]);

        $this->assertSame('unpaid', $order->payment_status);
        $this->assertNull($order->paid_at);
        $this->assertNull($order->payment_recorded_by_admin_id);

        $first = $this->createWorker([
            'pay',
            (string) $order->id,
            (string) $firstAdmin->id,
        ], 'OrderWorker.php');

        $second = $this->createWorker([
            'pay',
            (string) $order->id,
            (string) $secondAdmin->id,
        ], 'OrderWorker.php');

        $this->runWithLock(
            'orders',
            (int) $order->id,
            $first,
            $second
        );

        $results = [
            $this->workerResult($first),
            $this->workerResult($second),
        ];

        $accepted = array_values(array_filter(
            $results,
            fn(array $result): bool => $result['paid'] === true
        ));

        $rejected = array_values(array_filter(
            $results,
            fn(array $result): bool => $result['paid'] === false
        ));

        $this->assertCount(1, $accepted);
        $this->assertCount(1, $rejected);

        $this->assertSame(
            'Поръчката вече е отбелязана като платена.',
            $rejected[0]['message']
        );

        $order->refresh();

        $expectedAdminId = $results[0]['paid']
            ? $firstAdmin->id
            : $secondAdmin->id;

        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);

        $this->assertSame(
            (int) $expectedAdminId,
            (int) $order->payment_recorded_by_admin_id
        );

        $this->assertSame(
            (int) $expectedAdminId,
            (int) $accepted[0]['admin_id']
        );

        $this->assertSame(
            (int) $order->id,
            (int) $accepted[0]['order_id']
        );

        $this->assertSame('shipped', $order->status);
        $this->assertSame(5000, (int) $order->total_cents);
        $this->assertSame(1, $order->items()->count());
    }
}
