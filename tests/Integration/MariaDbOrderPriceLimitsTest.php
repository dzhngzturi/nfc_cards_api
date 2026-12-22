<?php

namespace Tests\Integration;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesOrderFixtures;

class MariaDbOrderPriceLimitsTest extends IntegrationTestCase
{
    use CreatesOrderFixtures;

    public function test_order_money_boundary_is_enforced_on_mariadb(): void
    {
        // The parent test case has verified the isolated testing database.
        Mail::fake();
        $this->assertTrue(
            SiteSetting::paymentMethods()['cash_on_delivery'],
            'Cash on delivery must be enabled in the testing database.'
        );

        DB::beginTransaction();

        try {
            $ordersBefore = DB::table('orders')->count();
            $itemsBefore = DB::table('order_items')->count();

            $variant = $this->createVariant(price: 4_294_967_295);
            $extra = $this->createVariant(price: 1);
            $data = $this->orderData($variant->id);

            // Multiplication would exceed the unsigned integer column range.
            $this->postJson('/api/orders', $data)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items.0.quantity');

            $data['items'][0]['quantity'] = 1;
            $data['items'][] = [
                'product_variant_id' => $extra->id,
                'quantity' => 1,
            ];

            // Both lines fit individually, but their sum does not.
            $this->postJson('/api/orders', $data)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items');

            $this->assertSame($ordersBefore, DB::table('orders')->count());
            $this->assertSame($itemsBefore, DB::table('order_items')->count());

            array_pop($data['items']);

            // At the exact boundary the order must still be stored without truncation.
            $response = $this->postJson('/api/orders', $data)
                ->assertCreated()
                ->assertJsonPath('order.total_cents', 4_294_967_295);

            $id = $response->json('order.id');

            $this->assertDatabaseHas('orders', [
                'id' => $id,
                'subtotal_cents' => 4_294_967_295,
                'total_cents' => 4_294_967_295,
            ]);

            $this->assertDatabaseHas('order_items', [
                'order_id' => $id,
                'unit_price_cents' => 4_294_967_295,
                'line_total_cents' => 4_294_967_295,
            ]);
        } finally {
            // No test products or orders are left in the dedicated test database.
            DB::rollBack();
        }
    }
}
