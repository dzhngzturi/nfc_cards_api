<?php

declare(strict_types=1);

namespace Tests\Integration\Concurrency;

use App\Services\Orders\OrderConfirmationService;
use Tests\Integration\Support\OrderConcurrencyTestCase;

final class OrderConfirmationConcurrencyTest extends OrderConcurrencyTestCase
{
    public function test_email_can_be_confirmed_only_once_concurrently(): void
    {
        $order = $this->createTestOrder();

        $this->assertNull($order->email_confirmed_at);
        $this->assertNotEmpty($order->email_confirm_token);

        $token = $order->email_confirm_token;

        $first = $this->createWorker([
            'confirm',
            (string) $order->id,
            $token,
        ], 'OrderWorker.php');

        $second = $this->createWorker([
            'confirm',
            (string) $order->id,
            $token,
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
            fn(array $result): bool =>
            $result['confirmed'] === true
        ));

        $rejected = array_values(array_filter(
            $results,
            fn(array $result): bool =>
            $result['confirmed'] === false
        ));

        $this->assertCount(1, $accepted);
        $this->assertCount(1, $rejected);

        $order->refresh();

        $this->assertNotNull($order->email_confirmed_at);
        $this->assertNull($order->email_confirm_token);

        $this->assertSame('pending', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertNull($order->paid_at);

        $this->assertSame(5000, (int) $order->total_cents);
        $this->assertSame(1, $order->items()->count());

        $confirmedAt = $order->getRawOriginal(
            'email_confirmed_at'
        );

        $confirmed = app(OrderConfirmationService::class)
            ->confirm((int) $order->id, $token);

        $this->assertFalse($confirmed);

        $order->refresh();

        $this->assertSame(
            $confirmedAt,
            $order->getRawOriginal('email_confirmed_at')
        );

        $this->assertNull($order->email_confirm_token);
    }
}
