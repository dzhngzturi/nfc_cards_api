<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class CatalogMediaValidationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    private Category $category;
    private Product $product;
    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->category = Category::create([
            'name' => 'Existing category',
            'slug' => 'existing-category',
            'image_url' => '/storage/categories/old.webp',
        ]);

        $this->product = Product::create([
            'name' => 'Existing product',
            'slug' => 'existing-product',
            'price_cents' => 0,
            'type' => 'nfc_card',
            'category_id' => $this->category->id,
            'is_active' => true,
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $this->product->id,
            'slug' => 'existing-variant',
            'name' => 'Existing variant',
            'price_cents' => 2500,
            'is_active' => true,
            'images' => ['front' => '/storage/products/old.webp'],
            'meta' => ['material' => 'PVC'],
        ]);
    }

    private function admin(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin, 'sanctum');
    }

    private function variantsUrl(): string
    {
        return "/api/admin/products/{$this->product->id}/variants";
    }

    private function variantUrl(): string
    {
        return $this->variantsUrl() . '/' . $this->variant->id;
    }

    private function variantPayload(): array
    {
        return [
            'name' => 'New variant',
            'slug' => 'new-variant',
            'price_cents' => 3500,
        ];
    }

    private function assertUnchanged(): void
    {
        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('product_variants', 1);
        $this->assertSame('/storage/categories/old.webp', $this->category->fresh()->image_url);
        $this->assertSame(['front' => '/storage/products/old.webp'], $this->variant->fresh()->images);
        $this->assertSame(['material' => 'PVC'], $this->variant->fresh()->meta);
    }

    public static function unsafeReferences(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:image/png;base64,AAAA'],
            'blob' => ['blob:https://example.com/id'],
            'file' => ['file:///private/image.webp'],
            'protocol relative' => ['//example.com/image.webp'],
            'credentials' => ['https://user:password@example.com/image.webp'],
            'missing host' => ['https:///image.webp'],
            'relative traversal' => ['/storage/products/../image.webp'],
            'encoded traversal' => ['/storage/products/%2e%2e/image.webp'],
            'double encoded traversal' => ['/storage/products/%252e%252e/image.webp'],
            'encoded backslash' => ['/storage/products/%5cimage.webp'],
            'backslash' => ['storage\\products\\image.webp'],
            'control character' => ["/storage/products/a\nb.webp"],
            'oversized' => ['https://example.com/' . str_repeat('a', 2049 - strlen('https://example.com/'))],
            'integer' => [123],
            'array' => [['image.webp']],
        ];
    }

    #[DataProvider('unsafeReferences')]
    public function test_unsafe_references_are_rejected_on_catalog_create_and_update(mixed $value): void
    {
        $this->admin();

        $this->postJson('/api/admin/categories', [
            'name' => 'New category',
            'image_url' => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors('image_url');

        $this->patchJson("/api/admin/categories/{$this->category->id}", [
            'image_url' => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors('image_url');

        $this->postJson($this->variantsUrl(), $this->variantPayload() + [
            'images' => ['front' => $value],
        ])->assertUnprocessable()->assertJsonValidationErrors('images.front');

        $this->patchJson($this->variantUrl(), [
            'images' => ['back' => $value],
        ])->assertUnprocessable()->assertJsonValidationErrors('images.back');

        $this->assertUnchanged();
    }

    public static function invalidVariantDocuments(): array
    {
        $deep = ['material' => 'PVC'];
        for ($i = 0; $i < 12; $i++) {
            $deep = ['nested' => $deep];
        }

        return [
            'images list' => ['images', ['/storage/products/front.webp']],
            'images string' => ['images', '/storage/products/front.webp'],
            'unknown image key' => ['images', ['side' => '/storage/products/side.webp']],
            'meta string' => ['meta', 'PVC'],
            'meta list' => ['meta', ['PVC', 'Matte']],
            'meta too deep' => ['meta', $deep],
            'meta too large' => ['meta', ['description' => str_repeat('a', 16_384)]],
        ];
    }

    #[DataProvider('invalidVariantDocuments')]
    public function test_invalid_variant_documents_are_rejected_on_create_and_update(
        string $field,
        mixed $value
    ): void {
        $this->admin();

        $this->postJson($this->variantsUrl(), $this->variantPayload() + [$field => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->putJson($this->variantUrl(), [$field => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertUnchanged();
    }

    public function test_uploaded_and_seeded_paths_and_external_urls_remain_supported(): void
    {
        $this->admin();

        $this->postJson('/api/admin/categories', [
            'name' => 'New category',
            'image_url' => '/storage/categories/cover.webp',
        ])->assertCreated()->assertJsonPath('image_url', '/storage/categories/cover.webp');

        $external = 'https://cdn.example.com/image.webp?v=2';

        $this->patchJson("/api/admin/categories/{$this->category->id}", [
            'image_url' => $external,
        ])->assertOk()->assertJsonPath('image_url', $external);

        $meta = [
            'material' => 'PVC',
            'finish' => 'Matte',
            'specs' => ['thickness' => 0.8, 'colors' => ['black', 'white']],
        ];

        $created = $this->postJson($this->variantsUrl(), $this->variantPayload() + [
            'images' => [
                'front' => '/assets/products/qr-cards/1.png',
                'back' => 'storage/products/back.webp',
            ],
            'meta' => $meta,
        ])->assertCreated()
            ->assertJsonPath('images.front', '/assets/products/qr-cards/1.png')
            ->assertJsonPath('images.back', 'storage/products/back.webp')
            ->assertJsonPath('meta', $meta);

        $id = $created->json('id');

        $this->getJson("/api/variants/{$id}")
            ->assertOk()
            ->assertJsonPath('images.front', '/assets/products/qr-cards/1.png');

        $this->patchJson($this->variantUrl(), [
            'images' => ['front' => $external, 'back' => '/storage/products/back.webp'],
            'meta' => $meta,
        ])->assertOk()
            ->assertJsonPath('images.front', $external)
            ->assertJsonPath('meta', $meta);

        $this->assertSame($meta, $this->variant->fresh()->meta);
    }

    public function test_optional_media_can_be_omitted_or_cleared_and_one_sided_variants_work(): void
    {
        $this->admin();

        $this->patchJson("/api/admin/categories/{$this->category->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('image_url', '/storage/categories/old.webp');

        $this->patchJson($this->variantUrl(), ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('images.front', '/storage/products/old.webp')
            ->assertJsonPath('meta.material', 'PVC');

        // The current editor sends an empty string on an unused side.
        $this->patchJson($this->variantUrl(), [
            'images' => ['front' => '/storage/products/front.webp', 'back' => ''],
        ])->assertOk()
            ->assertJsonPath('images.front', '/storage/products/front.webp')
            ->assertJsonPath('images.back', null);

        $this->assertSame(['material' => 'PVC'], $this->variant->fresh()->meta);

        $this->patchJson($this->variantUrl(), ['images' => null, 'meta' => null])
            ->assertOk()
            ->assertJsonPath('images', null)
            ->assertJsonPath('meta', null);

        $this->patchJson("/api/admin/categories/{$this->category->id}", ['image_url' => null])
            ->assertOk()
            ->assertJsonPath('image_url', null);

        $this->postJson($this->variantsUrl(), $this->variantPayload() + ['images' => null])
            ->assertCreated()
            ->assertJsonPath('images', null);
    }

    public function test_long_valid_front_is_copied_to_order_snapshot(): void
    {
        $url = 'https://example.com/' . str_repeat('a', 2048 - strlen('https://example.com/'));
        $this->variant->update(['images' => ['front' => $url]]);

        $order = $this->postJson('/api/orders', $this->orderData($this->variant->id))
            ->assertCreated();

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->json('order.id'),
            'image_front' => $url,
        ]);

        $this->variant->update(['images' => ['front' => '/storage/products/new.webp']]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->json('order.id'),
            'image_front' => $url,
        ]);
    }

    public function test_legacy_invalid_front_does_not_break_order_creation(): void
    {
        $legacy = ['front' => ['unexpected' => 'value']];
        $this->variant->update(['images' => $legacy]);

        $order = $this->postJson('/api/orders', $this->orderData($this->variant->id))
            ->assertCreated();

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->json('order.id'),
            'image_front' => null,
        ]);

        // The original catalog value is not destructively rewritten.
        $this->assertSame($legacy, $this->variant->fresh()->images);
    }
}
