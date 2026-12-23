<?php

namespace Tests\Integration;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Orders\OrderPricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesOrderFixtures;

class MariaDbCatalogAvailabilityTest extends IntegrationTestCase
{
    use CreatesOrderFixtures;

    public function test_catalog_and_order_pricing_share_effective_activity_on_mariadb(): void
    {
        DB::beginTransaction();

        try {
            $category = Category::create([
                'name' => 'Availability Test',
                'slug' => 'availability-' . Str::uuid(),
                'is_active' => false,
            ]);

            $variant = $this->createVariant();
            $product = $variant->product;
            $product->update(['category_id' => $category->id]);

            $pricing = app(OrderPricingService::class);
            $items = [['product_variant_id' => $variant->id, 'quantity' => 2]];

            $this->assertFalse(Product::query()->purchasable()->whereKey($product->id)->exists());
            $this->assertFalse(ProductVariant::query()->available()->whereKey($variant->id)->exists());

            try {
                $pricing->resolve($items);
                $this->fail('A variant of an inactive category must not be orderable.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('items.0.product_variant_id', $e->errors());
            }

            $category->update(['is_active' => true]);

            $this->assertTrue(Product::query()->purchasable()->whereKey($product->id)->exists());
            $this->assertTrue(ProductVariant::query()->available()->whereKey($variant->id)->exists());

            $result = $pricing->resolve($items);
            $this->assertSame(5000, $result['subtotal_cents']);

            $variant->update(['is_active' => false]);

            $this->assertFalse(Product::query()->purchasable()->whereKey($product->id)->exists());

            try {
                $pricing->resolve([['product_id' => $product->id, 'quantity' => 1]]);
                $this->fail('A product with no active variants must not use its base price.');
            } catch (ValidationException $e) {
                $this->assertSame(
                    ['This product has no available variants.'],
                    $e->errors()['items.0.product_id']
                );
            }
        } finally {
            DB::rollBack();
        }
    }
}
