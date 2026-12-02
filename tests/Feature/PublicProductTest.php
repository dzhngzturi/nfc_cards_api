<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicProductTest extends TestCase
{
    use RefreshDatabase;

    private function product(
        string $slug,
        ?int $categoryId,
        int $sortOrder = 0,
        bool $active = true
    ): Product {
        return Product::create([
            'name' => $slug,
            'slug' => $slug,
            'category_id' => $categoryId,
            'price_cents' => 0,
            'type' => 'nfc_card',
            'sort_order' => $sortOrder,
            'is_active' => $active,
        ]);
    }

    public function test_public_can_filter_products_by_category(): void
    {
        $first = Category::create([
            'name' => 'NFC',
            'slug' => 'nfc',
        ]);

        $second = Category::create([
            'name' => 'QR',
            'slug' => 'qr',
        ]);

        $this->product('nfc-card', $first->id);
        $this->product('qr-card', $second->id);

        $this->getJson("/api/products?category_id={$first->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.slug', 'nfc-card')
            ->assertJsonPath('0.category.slug', 'nfc');
    }

    public function test_public_products_follow_sort_order(): void
    {
        $this->product('last', null, 10);
        $this->product('first', null, 0);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('0.slug', 'first')
            ->assertJsonPath('1.slug', 'last');
    }

    public function test_inactive_products_are_hidden(): void
    {
        $this->product('visible', null);
        $this->product('hidden', null, 0, false);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.slug', 'visible');

        $this->getJson('/api/products/hidden')
            ->assertNotFound();
    }

    public function test_inactive_variants_are_hidden(): void
    {
        $product = $this->product('nfc-card', null);

        foreach (
            [
                ['black', true],
                ['hidden', false],
            ] as [$slug, $active]
        ) {
            ProductVariant::create([
                'product_id' => $product->id,
                'slug' => $slug,
                'name' => $slug,
                'price_cents' => 2500,
                'is_active' => $active,
                'is_custom_design' => false,
            ]);
        }

        $this->getJson('/api/products/nfc-card')
            ->assertOk()
            ->assertJsonCount(1, 'variants')
            ->assertJsonPath('variants.0.slug', 'black');
    }

    public function test_invalid_category_filter_is_rejected(): void
    {
        $this->getJson('/api/products?category_id=invalid')
            ->assertUnprocessable();
    }
}
