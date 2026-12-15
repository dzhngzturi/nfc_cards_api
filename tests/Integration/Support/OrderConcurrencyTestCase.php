<?php

declare(strict_types=1);

namespace Tests\Integration\Support;

use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\SiteSetting;
use App\Services\Orders\OrderService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Integration\ConcurrencyTestCase;
use Tests\Support\CreatesOrderFixtures;

abstract class OrderConcurrencyTestCase extends ConcurrencyTestCase
{
    use CreatesOrderFixtures;

    protected ?ProductVariant $variant = null;

    protected ?string $key = null;

    private array $admins = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->assertTrue(
            SiteSetting::paymentMethods()['cash_on_delivery'],
            'Cash on delivery must be enabled in the testing database.'
        );

        $this->key = Str::uuid()->toString();
        $this->variant = $this->createVariant();
    }

    protected function createOrderData(): array
    {
        $data = $this->orderData($this->variant->id);

        $data['idempotency_key'] = $this->key;

        return $data;
    }

    protected function createTestOrder(): Order
    {
        return app(OrderService::class)->create(
            $this->createOrderData()
        );
    }

    protected function createTestAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $this->admins[] = $admin;

        return $admin;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->key !== null) {
                $orders = Order::query()
                    ->where('idempotency_key', $this->key)
                    ->get();

                foreach ($orders as $order) {
                    $order->items()->delete();
                    $order->delete();
                }
            }

            if ($this->variant !== null) {
                $product = $this->variant->product;

                $this->variant->delete();
                $product?->delete();
            }

            foreach ($this->admins as $admin) {
                $admin->delete();
            }
        } finally {
            parent::tearDown();
        }
    }
}
