<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogPriceValidationTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;
    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin, 'sanctum');

        $this->product = Product::create([
            'name' => 'Existing product',
            'slug' => 'existing-product',
            'type' => 'nfc_card',
            'price_cents' => 2000,
            'is_active' => true,
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $this->product->id,
            'name' => 'Existing variant',
            'slug' => 'existing-variant',
            'price_cents' => 2500,
            'is_active' => true,
        ]);
    }

    private function createProductPayload(): array
    {
        return [
            'name' => 'New product',
            'slug' => 'new-product',
            'type' => 'nfc_card',
        ];
    }

    private function createVariantPayload(): array
    {
        return [
            'name' => 'New variant',
            'slug' => 'new-variant',
        ];
    }

    private function productsUrl(): string
    {
        return '/api/admin/products';
    }

    private function productUrl(): string
    {
        return $this->productsUrl() . '/' . $this->product->id;
    }

    private function variantsUrl(): string
    {
        return $this->productUrl() . '/variants';
    }

    private function variantUrl(): string
    {
        return $this->variantsUrl() . '/' . $this->variant->id;
    }

    public static function invalidPrices(): array
    {
        return [
            'boolean true' => [true],
            'boolean false' => [false],
            'fractional number' => [12.5],
            'whole float' => [12.0],
            'decimal string' => ['12.50'],
            'exponent string' => ['1e2'],
            'negative integer' => [-1],
            'negative string' => ['-1'],
            'above maximum' => [4_294_967_296],
            'above maximum string' => ['4294967296'],
            'null' => [null],
            'empty string' => [''],
            'array' => [[100]],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function test_invalid_prices_are_rejected_by_all_four_catalog_operations(mixed $value): void
    {
        $price = ['price_cents' => $value];

        // Preserve the float type on the wire, even for an integral float.
        $this->json('POST', $this->productsUrl(), $this->createProductPayload() + $price, [], JSON_PRESERVE_ZERO_FRACTION)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->json('PATCH', $this->productUrl(), $price, [], JSON_PRESERVE_ZERO_FRACTION)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->json('POST', $this->variantsUrl(), $this->createVariantPayload() + $price, [], JSON_PRESERVE_ZERO_FRACTION)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->json('PATCH', $this->variantUrl(), $price, [], JSON_PRESERVE_ZERO_FRACTION)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 1);
        $this->assertSame(2000, $this->product->fresh()->price_cents);
        $this->assertSame(2500, $this->variant->fresh()->price_cents);
    }

    public static function validPrices(): array
    {
        return [
            'free' => [0, 0],
            'integer' => [3500, 3500],
            'integer string' => ['3500', 3500],
            'maximum' => [4_294_967_295, 4_294_967_295],
            'maximum string' => ['4294967295', 4_294_967_295],
        ];
    }

    #[DataProvider('validPrices')]
    public function test_valid_prices_are_stored_as_integer_cents_by_all_four_operations(
        int|string $value,
        int $expected
    ): void {
        $price = ['price_cents' => $value];

        $createdProduct = $this->postJson($this->productsUrl(), $this->createProductPayload() + $price)
            ->assertCreated()
            ->assertJsonPath('price_cents', $expected)
            ->json('id');

        $this->patchJson($this->productUrl(), $price)
            ->assertOk()
            ->assertJsonPath('price_cents', $expected);

        $createdVariant = $this->postJson($this->variantsUrl(), $this->createVariantPayload() + $price)
            ->assertCreated()
            ->assertJsonPath('price_cents', $expected)
            ->json('id');

        $this->patchJson($this->variantUrl(), $price)
            ->assertOk()
            ->assertJsonPath('price_cents', $expected);

        $this->assertDatabaseHas('products', ['id' => $createdProduct, 'price_cents' => $expected]);
        $this->assertDatabaseHas('product_variants', ['id' => $createdVariant, 'price_cents' => $expected]);
        $this->assertSame($expected, $this->product->fresh()->price_cents);
        $this->assertSame($expected, $this->variant->fresh()->price_cents);
    }

    public function test_price_is_required_when_creating_but_optional_when_updating(): void
    {
        $this->postJson($this->productsUrl(), $this->createProductPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->postJson($this->variantsUrl(), $this->createVariantPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_cents');

        $this->patchJson($this->productUrl(), ['name' => 'Renamed product'])
            ->assertOk()
            ->assertJsonPath('price_cents', 2000);

        $this->patchJson($this->variantUrl(), ['name' => 'Renamed variant'])
            ->assertOk()
            ->assertJsonPath('price_cents', 2500);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 1);
    }
}
