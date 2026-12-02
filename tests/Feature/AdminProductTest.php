<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminProductTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'super_admin'])
        );
    }

    private function product(string $slug = 'test-product'): Product
    {
        return Product::create([
            'name' => 'Test Product',
            'slug' => $slug,
            'description' => 'Test description',
            'price_cents' => 2500,
            'type' => 'nfc_card',
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_create_product(): void
    {
        $this->postJson('/api/admin/products', [
            'name' => 'NFC Card',
        ])->assertUnauthorized();
    }

    public function test_regular_user_cannot_create_product(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'user'])
        );

        $this->postJson('/api/admin/products', [
            'name' => 'NFC Card',
        ])->assertForbidden();
    }

    public function test_admin_can_create_product_with_category(): void
    {
        $this->admin();

        $category = Category::create([
            'name' => 'NFC Cards',
            'slug' => 'nfc-cards',
        ]);

        $this->postJson('/api/admin/products', [
            'category_id' => $category->id,
            'name' => 'Premium NFC Card',
            'price_cents' => 3500,
            'type' => 'nfc_card',
        ])
            ->assertCreated()
            ->assertJsonPath('slug', 'premium-nfc-card')
            ->assertJsonPath('category_id', $category->id);

        $this->assertDatabaseHas('products', [
            'slug' => 'premium-nfc-card',
            'category_id' => $category->id,
        ]);
    }

    public function test_admin_can_update_product(): void
    {
        $this->admin();

        $product = $this->product();

        $this->patchJson("/api/admin/products/{$product->id}", [
            'name' => 'Updated Product',
            'price_cents' => 3000,
        ])
            ->assertOk()
            ->assertJsonPath('name', 'Updated Product')
            ->assertJsonPath('price_cents', 3000);
    }

    public function test_admin_can_deactivate_product_without_deleting_variants(): void
    {
        $this->admin();

        $product = $this->product();

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'slug' => 'black',
            'name' => 'Black',
            'price_cents' => 2500,
            'sort_order' => 0,
            'is_active' => true,
            'is_custom_design' => false,
        ]);

        $this->deleteJson("/api/admin/products/{$product->id}")
            ->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_admin_can_reactivate_product(): void
    {
        $this->admin();

        $product = $this->product();
        $product->update(['is_active' => false]);

        $this->patchJson("/api/admin/products/{$product->id}", [
            'is_active' => true,
        ])
            ->assertOk()
            ->assertJsonPath('is_active', true);
    }

    public function test_admin_can_reorder_products(): void
    {
        $this->admin();

        $first = $this->product('first-product');
        $second = $this->product('second-product');

        $this->postJson('/api/admin/products/reorder', [
            'ids' => [$second->id, $first->id],
        ])->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $second->id,
            'sort_order' => 0,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $first->id,
            'sort_order' => 1,
        ]);
    }

    public function test_admin_cannot_create_product_with_invalid_category(): void
    {
        $this->admin();

        $this->postJson('/api/admin/products', [
            'category_id' => 999999,
            'name' => 'Invalid Product',
            'price_cents' => 2500,
            'type' => 'nfc_card',
        ])->assertUnprocessable();
    }

    public function test_admin_cannot_create_duplicate_product_slug(): void
    {
        $this->admin();

        $this->product('existing-product');

        $this->postJson('/api/admin/products', [
            'name' => 'Another Product',
            'slug' => 'existing-product',
            'price_cents' => 2500,
            'type' => 'nfc_card',
        ])->assertUnprocessable();
    }


    public function test_public_cannot_view_inactive_variant(): void
    {
        $product = $this->product();

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'slug' => 'inactive',
            'name' => 'Inactive Variant',
            'price_cents' => 2500,
            'is_active' => false,
            'is_custom_design' => false,
        ]);

        $this->getJson("/api/variants/{$variant->id}")
            ->assertNotFound();
    }

    public function test_public_cannot_view_variant_of_inactive_product(): void
    {
        $product = $this->product();
        $product->update(['is_active' => false]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'slug' => 'black',
            'name' => 'Black',
            'price_cents' => 2500,
            'is_active' => true,
            'is_custom_design' => false,
        ]);

        $this->getJson("/api/variants/{$variant->id}")
            ->assertNotFound();
    }
}
