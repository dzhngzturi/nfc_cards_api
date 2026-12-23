<?php

namespace Tests\Feature;

use App\Mail\ConfirmOrderMail;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function category(string $slug, bool $active = true): Category
    {
        return Category::create([
            'name' => $slug,
            'slug' => $slug,
            'is_active' => $active,
        ]);
    }

    private function product(
        string $slug,
        ?Category $category = null,
        bool $active = true
    ): Product {
        return Product::create([
            'name' => $slug,
            'slug' => $slug,
            'price_cents' => 2000,
            'type' => 'single_card',
            'category_id' => $category?->id,
            'is_active' => $active,
        ]);
    }

    private function variant(
        Product $product,
        string $slug,
        bool $active = true
    ): ProductVariant {
        return ProductVariant::create([
            'product_id' => $product->id,
            'slug' => $slug,
            'name' => $slug,
            'price_cents' => 2500,
            'is_active' => $active,
            'is_custom_design' => false,
            'images' => [],
            'meta' => [],
        ]);
    }

    private function payload(array $items): array
    {
        return [
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'currency' => 'EUR',
            'payment_method' => 'cash_on_delivery',
            'items' => $items,
        ];
    }

    public function test_inactive_category_hides_products_and_variants_from_all_public_endpoints(): void
    {
        $hidden = $this->category('hidden', false);
        $standalone = $this->product('hidden-standalone', $hidden);
        $withVariants = $this->product('hidden-with-variants', $hidden);
        $variant = $this->variant($withVariants, 'black');

        $visibleCategory = $this->category('visible');
        $visible = $this->product('visible-product', $visibleCategory);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $visibleCategory->id);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $visible->id);

        $this->getJson("/api/products?category_id={$hidden->id}")
            ->assertOk()
            ->assertJsonCount(0);

        $this->getJson("/api/products/{$standalone->slug}")->assertNotFound();
        $this->getJson("/api/products/{$withVariants->slug}")->assertNotFound();
        $this->getJson("/api/variants/{$variant->id}")->assertNotFound();
    }

    public function test_checkout_rejects_standalone_product_in_inactive_category(): void
    {
        $category = $this->category('hidden', false);
        $product = $this->product('standalone', $category);

        $this->postJson('/api/orders', $this->payload([[
            'product_id' => $product->id,
            'quantity' => 1,
        ]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        Mail::assertNothingQueued();
    }

    public function test_checkout_rejects_active_variant_in_inactive_category(): void
    {
        $category = $this->category('hidden', false);
        $product = $this->product('card', $category);
        $variant = $this->variant($product, 'black');

        $this->postJson('/api/orders', $this->payload([[
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_variant_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        Mail::assertNothingQueued();
    }

    public function test_active_standalone_products_with_or_without_category_remain_orderable(): void
    {
        $category = $this->category('visible');
        $categorized = $this->product('categorized', $category);
        $uncategorized = $this->product('uncategorized');

        $this->getJson('/api/products')->assertOk()->assertJsonCount(2);
        $this->getJson("/api/products?category_id={$category->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $categorized->id);
        $this->getJson("/api/products/{$uncategorized->slug}")
            ->assertOk()
            ->assertJsonPath('category', null)
            ->assertJsonPath('variants', []);

        $this->postJson('/api/orders', $this->payload([
            ['product_id' => $categorized->id, 'quantity' => 1],
            ['product_id' => $uncategorized->id, 'quantity' => 2],
        ]))
            ->assertCreated()
            ->assertJsonPath('order.total_cents', 6000);

        $this->assertDatabaseCount('order_items', 2);
    }

    public function test_all_inactive_variants_hide_product_without_allowing_base_price_checkout(): void
    {
        $product = $this->product('no-available-variants', $this->category('visible'));
        $first = $this->variant($product, 'first', false);
        $this->variant($product, 'second', false);

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0);
        $this->getJson("/api/products/{$product->slug}")->assertNotFound();
        $this->getJson("/api/variants/{$first->id}")->assertNotFound();

        $this->postJson('/api/orders', $this->payload([[
            'product_id' => $product->id,
            'quantity' => 1,
        ]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.product_id' => 'This product has no available variants.',
            ]);

        $this->assertDatabaseCount('orders', 0);

        // One active variant restores the product, not the disabled variants.
        $first->update(['is_active' => true]);

        $this->getJson("/api/products/{$product->slug}")
            ->assertOk()
            ->assertJsonCount(1, 'variants')
            ->assertJsonPath('variants.0.id', $first->id);

        $this->postJson('/api/orders', $this->payload([[
            'product_variant_id' => $first->id,
            'quantity' => 2,
        ]]))
            ->assertCreated()
            ->assertJsonPath('order.total_cents', 5000);
    }

    public function test_inactive_parent_product_hides_even_active_variants(): void
    {
        $product = $this->product('disabled-product', $this->category('visible'), false);
        $variant = $this->variant($product, 'black');

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0);
        $this->getJson("/api/products/{$product->slug}")->assertNotFound();
        $this->getJson("/api/variants/{$variant->id}")->assertNotFound();

        $this->postJson('/api/orders', $this->payload([[
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_variant_id');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_category_reactivation_preserves_individual_product_and_variant_flags(): void
    {
        $category = $this->category('category');
        $product = $this->product('active-product', $category);
        $disabled = $this->product('disabled-product', $category, false);
        $activeVariant = $this->variant($product, 'active');
        $disabledVariant = $this->variant($product, 'disabled', false);

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/admin/categories/{$category->id}", [
            'is_active' => false,
        ])->assertOk();

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0);
        $this->assertTrue($product->fresh()->is_active);
        $this->assertFalse($disabled->fresh()->is_active);
        $this->assertTrue($activeVariant->fresh()->is_active);
        $this->assertFalse($disabledVariant->fresh()->is_active);

        $this->patchJson("/api/admin/categories/{$category->id}", [
            'is_active' => true,
        ])->assertOk();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $product->id)
            ->assertJsonCount(1, '0.variants')
            ->assertJsonPath('0.variants.0.id', $activeVariant->id);

        $this->getJson("/api/products/{$disabled->slug}")->assertNotFound();
        $this->getJson("/api/variants/{$disabledVariant->id}")->assertNotFound();
        $this->getJson("/api/variants/{$activeVariant->id}")->assertOk();
    }

    public function test_admin_catalog_still_contains_hidden_products_and_variants(): void
    {
        $category = $this->category('hidden', false);
        $product = $this->product('hidden-product', $category, false);
        $variant = $this->variant($product, 'disabled', false);

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin, 'sanctum');

        $this->getJson('/api/admin/categories')
            ->assertOk()
            ->assertJsonPath('0.id', $category->id)
            ->assertJsonPath('0.is_active', false);

        $this->getJson('/api/admin/products')
            ->assertOk()
            ->assertJsonPath('0.id', $product->id)
            ->assertJsonPath('0.is_active', false)
            ->assertJsonPath('0.variants.0.id', $variant->id)
            ->assertJsonPath('0.variants.0.is_active', false);

        $this->getJson("/api/admin/products/{$product->id}/variants/{$variant->id}")
            ->assertOk()
            ->assertJsonPath('id', $variant->id);

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0);
    }

    public function test_existing_order_replay_survives_deactivation_but_new_order_is_rejected(): void
    {
        $category = $this->category('visible');
        $product = $this->product('card', $category);
        $variant = $this->variant($product, 'black');

        $payload = $this->payload([[
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]]);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $response = $this->postJson('/api/orders', $payload, $headers)
            ->assertCreated();

        $orderId = $response->json('order.id');
        $guestToken = $response->json('order.guest_token');

        $category->update(['is_active' => false]);

        $this->postJson('/api/orders', $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('order.id', $orderId);

        $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => (string) Str::uuid(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_variant_id');

        $this->getJson("/api/orders/{$orderId}", [
            'X-Guest-Token' => $guestToken,
        ])
            ->assertOk()
            ->assertJsonPath('order.id', $orderId);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }
}
