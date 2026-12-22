<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class OrderPriceLimitsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    // Keep the expected DB boundary independent of the production constant.
    private const MAX_CENTS = 4_294_967_295;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
    }

    private function product(int $price): Product
    {
        return Product::create([
            'name' => 'Test product',
            'slug' => 'test-product-' . Str::uuid(),
            'price_cents' => $price,
            'type' => 'nfc_card',
            'is_active' => true,
        ]);
    }

    private function assertNoOrderWasCreated(): void
    {
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        Mail::assertNothingQueued();
    }

    public function test_admin_product_create_enforces_maximum_price(): void
    {
        $this->admin();

        $payload = [
            'name' => 'Boundary product',
            'type' => 'nfc_card',
            'price_cents' => self::MAX_CENTS + 1,
        ];

        $this->postJson('/api/admin/products', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->assertDatabaseCount('products', 0);

        $payload['price_cents'] = self::MAX_CENTS;

        $response = $this->postJson('/api/admin/products', $payload)
            ->assertCreated();

        $this->assertDatabaseHas('products', [
            'id' => $response->json('id'),
            'price_cents' => self::MAX_CENTS,
        ]);
    }

    public function test_admin_product_update_enforces_maximum_price(): void
    {
        $this->admin();

        $product = $this->product(2500);
        $url = "/api/admin/products/{$product->id}";

        $this->patchJson($url, ['price_cents' => self::MAX_CENTS + 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->assertSame(2500, $product->fresh()->price_cents);

        $this->patchJson($url, ['price_cents' => self::MAX_CENTS])
            ->assertOk()
            ->assertJsonPath('price_cents', self::MAX_CENTS);
    }

    public function test_admin_variant_create_and_update_enforce_maximum_price(): void
    {
        $this->admin();

        $product = $this->product(0);
        $url = "/api/admin/products/{$product->id}/variants";

        $payload = [
            'slug' => 'boundary-variant',
            'name' => 'Boundary variant',
            'price_cents' => self::MAX_CENTS + 1,
        ];

        $this->postJson($url, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->assertDatabaseCount('product_variants', 0);

        $payload['price_cents'] = self::MAX_CENTS;

        $id = $this->postJson($url, $payload)
            ->assertCreated()
            ->json('id');

        $this->patchJson("{$url}/{$id}", [
            'price_cents' => self::MAX_CENTS + 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->assertDatabaseHas('product_variants', [
            'id' => $id,
            'price_cents' => self::MAX_CENTS,
        ]);

        $this->patchJson("{$url}/{$id}", ['price_cents' => 0])
            ->assertOk();

        $this->patchJson("{$url}/{$id}", ['price_cents' => self::MAX_CENTS])
            ->assertOk();

        $this->assertDatabaseHas('product_variants', [
            'id' => $id,
            'price_cents' => self::MAX_CENTS,
        ]);
    }

    public function test_variant_line_total_cannot_exceed_database_limit(): void
    {
        $variant = $this->createVariant(price: 42_949_673);
        $data = $this->orderData($variant->id);
        $data['items'][0]['quantity'] = 100;

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->assertNoOrderWasCreated();
    }

    public function test_plain_product_line_total_cannot_exceed_database_limit(): void
    {
        $product = $this->product(self::MAX_CENTS);
        $data = $this->orderData(0);
        $data['items'] = [
            ['product_id' => $product->id, 'quantity' => 2],
        ];

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->assertNoOrderWasCreated();
    }

    public function test_order_subtotal_cannot_exceed_database_limit(): void
    {
        $first = $this->createVariant(price: 2_147_483_648);
        $second = $this->product(2_147_483_648);
        $data = $this->orderData($first->id);
        $data['items'] = [
            ['product_variant_id' => $first->id, 'quantity' => 1],
            ['product_id' => $second->id, 'quantity' => 1],
        ];

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertNoOrderWasCreated();
    }

    public function test_line_total_can_equal_database_limit(): void
    {
        $variant = $this->createVariant(price: 1_431_655_765);
        $data = $this->orderData($variant->id);
        $data['items'][0]['quantity'] = 3;

        $response = $this->postJson('/api/orders', $data)
            ->assertCreated()
            ->assertJsonPath('order.total_cents', self::MAX_CENTS);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order.id'),
            'subtotal_cents' => self::MAX_CENTS,
            'total_cents' => self::MAX_CENTS,
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $response->json('order.id'),
            'unit_price_cents' => 1_431_655_765,
            'quantity' => 3,
            'line_total_cents' => self::MAX_CENTS,
        ]);
    }

    public function test_subtotal_can_equal_database_limit_across_multiple_lines(): void
    {
        $first = $this->createVariant(price: 2_147_483_648);
        $second = $this->product(2_147_483_647);
        $data = $this->orderData($first->id);
        $data['items'] = [
            ['product_variant_id' => $first->id, 'quantity' => 1],
            ['product_id' => $second->id, 'quantity' => 1],
        ];

        $response = $this->postJson('/api/orders', $data)
            ->assertCreated()
            ->assertJsonPath('order.total_cents', self::MAX_CENTS);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order.id'),
            'subtotal_cents' => self::MAX_CENTS,
            'total_cents' => self::MAX_CENTS,
        ]);

        $this->assertDatabaseCount('order_items', 2);
    }

    public function test_zero_price_still_works(): void
    {
        $variant = $this->createVariant(price: 0);

        $this->postJson('/api/orders', $this->orderData($variant->id))
            ->assertCreated()
            ->assertJsonPath('order.total_cents', 0);
    }
}
