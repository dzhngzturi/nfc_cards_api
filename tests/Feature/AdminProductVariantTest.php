<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminProductVariantTest extends TestCase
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
            'price_cents' => 0,
            'type' => 'nfc_card',
            'is_active' => true,
        ]);
    }

    private function variant(
        Product $product,
        string $slug = 'black'
    ): ProductVariant {
        return ProductVariant::create([
            'product_id' => $product->id,
            'slug' => $slug,
            'name' => 'Black',
            'price_cents' => 2500,
            'is_active' => true,
            'is_custom_design' => false,
        ]);
    }

    public function test_guest_cannot_create_variant(): void
    {
        $product = $this->product();

        $this->postJson("/api/admin/products/{$product->id}/variants", [
            'slug' => 'black',
            'name' => 'Black',
            'price_cents' => 2500,
        ])->assertUnauthorized();
    }

    public function test_regular_user_cannot_create_variant(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'user'])
        );

        $product = $this->product();

        $this->postJson("/api/admin/products/{$product->id}/variants", [
            'slug' => 'black',
            'name' => 'Black',
            'price_cents' => 2500,
        ])->assertForbidden();
    }

    public function test_admin_can_create_variant(): void
    {
        $this->admin();

        $product = $this->product();

        $this->postJson("/api/admin/products/{$product->id}/variants", [
            'slug' => 'black',
            'name' => 'Black',
            'price_cents' => 2500,
            'images' => [
                'front' => '/storage/products/black-front.jpg',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('slug', 'black')
            ->assertJsonPath('price_cents', 2500);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'slug' => 'black',
        ]);
    }

    public function test_admin_can_update_variant(): void
    {
        $this->admin();

        $product = $this->product();
        $variant = $this->variant($product);

        $this->patchJson(
            "/api/admin/products/{$product->id}/variants/{$variant->id}",
            [
                'name' => 'Premium Black',
                'price_cents' => 3500,
            ]
        )
            ->assertOk()
            ->assertJsonPath('name', 'Premium Black')
            ->assertJsonPath('price_cents', 3500);
    }

    public function test_admin_can_deactivate_variant(): void
    {
        $this->admin();

        $product = $this->product();
        $variant = $this->variant($product);

        $this->deleteJson(
            "/api/admin/products/{$product->id}/variants/{$variant->id}"
        )->assertOk();

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'is_active' => false,
        ]);
    }

    public function test_admin_can_reactivate_variant(): void
    {
        $this->admin();

        $product = $this->product();
        $variant = $this->variant($product);

        $variant->update(['is_active' => false]);

        $this->patchJson(
            "/api/admin/products/{$product->id}/variants/{$variant->id}",
            ['is_active' => true]
        )
            ->assertOk()
            ->assertJsonPath('is_active', true);
    }

    public function test_admin_can_reorder_variants(): void
    {
        $this->admin();

        $product = $this->product();
        $first = $this->variant($product, 'black');
        $second = $this->variant($product, 'white');

        $this->postJson(
            "/api/admin/products/{$product->id}/variants/reorder",
            ['ids' => [$second->id, $first->id]]
        )->assertOk();

        $this->assertDatabaseHas('product_variants', [
            'id' => $second->id,
            'sort_order' => 0,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'id' => $first->id,
            'sort_order' => 1,
        ]);
    }

    public function test_admin_cannot_modify_variant_of_another_product(): void
    {
        $this->admin();

        $productA = $this->product('product-a');
        $productB = $this->product('product-b');

        $variant = $this->variant($productB);

        $this->patchJson(
            "/api/admin/products/{$productA->id}/variants/{$variant->id}",
            ['price_cents' => 9999]
        )->assertNotFound();

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'price_cents' => 2500,
        ]);
    }

    public function test_admin_cannot_create_duplicate_variant_slug(): void
    {
        $this->admin();

        $product = $this->product();
        $this->variant($product);

        $this->postJson("/api/admin/products/{$product->id}/variants", [
            'slug' => 'black',
            'name' => 'Another Black',
            'price_cents' => 3000,
        ])->assertUnprocessable();
    }

    public function test_admin_cannot_reorder_variant_of_another_product(): void
    {
        $this->admin();

        $productA = $this->product('product-a');
        $productB = $this->product('product-b');

        $variant = $this->variant($productB);

        $this->postJson(
            "/api/admin/products/{$productA->id}/variants/reorder",
            ['ids' => [$variant->id]]
        )->assertUnprocessable();
    }
}
