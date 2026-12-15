<?php

declare(strict_types=1);

namespace Tests\Integration\Concurrency;

use App\Models\Order;
use Illuminate\Support\Str;
use Tests\Integration\Support\OrderConcurrencyTestCase;

final class OrderCreationConcurrencyTest extends OrderConcurrencyTestCase
{
    public function test_same_key_creates_only_one_order(): void
    {
        $data = $this->createOrderData();

        [$first, $second] = $this->executeConcurrentOrders(
            $data,
            $data
        );

        $this->assertTrue($first['created']);
        $this->assertTrue($second['created']);

        $this->assertSame(
            $first['order_id'],
            $second['order_id']
        );

        $this->assertNotEmpty($first['guest_token']);

        $this->assertSame(
            $first['guest_token'],
            $second['guest_token']
        );

        $order = $this->assertSingleOrder();

        $this->assertSame(
            (int) $order->id,
            (int) $first['order_id']
        );

        $this->assertSame(
            $order->guest_token,
            $first['guest_token']
        );

        $this->assertSame(
            5000,
            (int) $order->total_cents
        );

        $item = $order->items()->firstOrFail();

        $this->assertSame(2, (int) $item->quantity);
        $this->assertSame(2500, (int) $item->unit_price_cents);
        $this->assertSame(5000, (int) $item->line_total_cents);
    }

    public function test_same_key_with_different_payload_returns_conflict(): void
    {
        $firstData = $this->createOrderData();

        $secondData = $firstData;
        $secondData['items'][0]['quantity'] = 3;

        $results = $this->executeConcurrentOrders(
            $firstData,
            $secondData
        );

        $accepted = array_values(array_filter(
            $results,
            fn(array $result): bool => $result['created'] === true
        ));

        $rejected = array_values(array_filter(
            $results,
            fn(array $result): bool => $result['created'] === false
        ));

        $this->assertCount(1, $accepted);
        $this->assertCount(1, $rejected);

        $this->assertSame(409, $rejected[0]['status']);

        $order = $this->assertSingleOrder();

        $this->assertSame(
            (int) $order->id,
            (int) $accepted[0]['order_id']
        );

        $expectedQuantity = $results[0]['created'] ? 2 : 3;

        $this->assertSame(
            $expectedQuantity,
            (int) $order->items()->firstOrFail()->quantity
        );

        $this->assertSame(
            $expectedQuantity * 2500,
            (int) $order->total_cents
        );
    }

    private function executeConcurrentOrders(
        array $firstData,
        array $secondData
    ): array {
        $barrier = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'turitech-order-' . Str::uuid();

        $first = $this->createWorker([
            'create',
            json_encode($firstData, JSON_THROW_ON_ERROR),
            $barrier,
        ], 'OrderWorker.php');

        $second = $this->createWorker([
            'create',
            json_encode($secondData, JSON_THROW_ON_ERROR),
            $barrier,
        ], 'OrderWorker.php');

        $this->runWithBarrier(
            $barrier,
            $first,
            $second
        );

        return [
            $this->workerResult($first),
            $this->workerResult($second),
        ];
    }

    private function assertSingleOrder(): Order
    {
        $orders = Order::query()
            ->where('idempotency_key', $this->key)
            ->get();

        $this->assertCount(1, $orders);

        $order = $orders->first();

        $this->assertSame(1, $order->items()->count());
        $this->assertNotEmpty($order->request_hash);

        return $order;
    }
}
