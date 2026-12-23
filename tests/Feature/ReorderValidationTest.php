<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReorderValidationTest extends TestCase
{
    use RefreshDatabase;

    private array $lists;
    private ProductVariant $foreignVariant;
    private SiteSection $foreignSection;
    private SiteSection $trashedSection;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));

        $categories = [];
        $products = [];
        $variants = [];
        $sections = [];

        foreach ([true, false] as $i => $active) {
            $categories[] = Category::create([
                'name' => "Category $i",
                'slug' => "reorder-category-$i",
                'sort_order' => 5 + $i,
                'is_active' => $active,
            ]);

            $products[] = Product::create([
                'name' => "Product $i",
                'slug' => "reorder-product-$i",
                'price_cents' => 2500,
                'type' => 'nfc_card',
                'category_id' => $categories[$i]->id,
                'sort_order' => 8 + $i,
                'is_active' => $active,
            ]);

            $variants[] = ProductVariant::create([
                'product_id' => $products[0]->id,
                'name' => "Variant $i",
                'slug' => "reorder-variant-$i",
                'price_cents' => 2500,
                'sort_order' => 11 + $i,
                'is_active' => $active,
            ]);

            $sections[] = $this->section('home', "reorder-section-$i", 14 + $i, $active);
        }

        $this->foreignVariant = ProductVariant::create([
            'product_id' => $products[1]->id,
            'name' => 'Other product variant',
            'slug' => 'other-variant',
            'price_cents' => 2500,
            'sort_order' => 20,
        ]);
        $this->foreignSection = $this->section('qr-menu', 'other-page', 21);
        $this->trashedSection = $this->section('home', 'trashed-section', 22);
        $this->trashedSection->delete();

        $this->lists = [
            'categories' => ['/api/admin/categories/reorder', $categories],
            'products' => ['/api/admin/products/reorder', $products],
            'product_variants' => ["/api/admin/products/{$products[0]->id}/variants/reorder", $variants],
            'site_sections' => ['/api/admin/site/sections/reorder?page_key=home', $sections],
        ];
    }

    private function section(string $page, string $key, int $position, bool $active = true): SiteSection
    {
        return SiteSection::create([
            'page_key' => $page,
            'key' => $key,
            'title' => $key,
            'type' => 'cards',
            'content' => ['heading' => 'Test'],
            'settings' => [],
            'position' => $position,
            'is_active' => $active,
        ]);
    }

    private function positions(): array
    {
        $positions = [];

        foreach (array_keys($this->lists) as $table) {
            $column = $table === 'site_sections' ? 'position' : 'sort_order';
            // Include other products, inactive rows and soft-deleted sections.
            $positions[$table] = DB::table($table)
                ->orderBy('id')
                ->pluck($column, 'id')
                ->map(static fn($value): int => (int) $value)
                ->all();
        }

        return $positions;
    }

    public static function invalidLists(): array
    {
        return [
            'missing' => ['missing'],
            'empty' => ['empty'],
            'associative keys' => ['associative'],
            'duplicate' => ['duplicate'],
            'duplicate numeric string' => ['duplicate string'],
            'unknown ID' => ['unknown'],
            'incomplete (inactive row omitted)' => ['incomplete'],
            'boolean ID' => ['boolean'],
            'fractional ID' => ['fractional'],
            'whole float ID' => ['float'],
            'negative ID' => ['negative'],
            'zero ID' => ['zero'],
            'non-array' => ['scalar'],
        ];
    }

    #[DataProvider('invalidLists')]
    public function test_invalid_lists_never_change_order(string $case): void
    {
        $before = $this->positions();

        foreach ($this->lists as [$url, [$first, $second]]) {
            $a = $first->id;
            $b = $second->id;
            $payload = match ($case) {
                'missing' => [],
                'empty' => ['ids' => []],
                'associative' => ['ids' => ['first' => $b, 'second' => $a]],
                'duplicate' => ['ids' => [$a, $a]],
                'duplicate string' => ['ids' => [$a, (string) $a]],
                'unknown' => ['ids' => [$a, 999999999]],
                'incomplete' => ['ids' => [$a]],
                'boolean' => ['ids' => [true, $b]],
                'fractional' => ['ids' => [$a + 0.5, $b]],
                'float' => ['ids' => [(float) $a, $b]],
                'negative' => ['ids' => [-$a, $b]],
                'zero' => ['ids' => [0, $b]],
                'scalar' => ['ids' => "$a,$b"],
            };

            $this->json('POST', $url, $payload, [], JSON_PRESERVE_ZERO_FRACTION)
                ->assertUnprocessable();
            $this->assertSame($before, $this->positions(), $url);
        }
    }

    public static function listTypes(): array
    {
        return [
            'categories' => ['categories'],
            'products' => ['products'],
            'variants' => ['product_variants'],
            'CMS sections' => ['site_sections'],
        ];
    }

    #[DataProvider('listTypes')]
    public function test_complete_list_assigns_contiguous_positions(string $table): void
    {
        [$url, [$first, $second]] = $this->lists[$table];
        $expected = $this->positions();
        $expected[$table][$second->id] = 0;
        $expected[$table][$first->id] = 1;

        $this->postJson($url, ['ids' => [$second->id, $first->id]])
            ->assertOk();
        $this->assertSame($expected, $this->positions());

        // Preserve compatibility with integer IDs supplied as strings.
        $expected[$table][$first->id] = 0;
        $expected[$table][$second->id] = 1;
        $this->postJson($url, ['ids' => [(string) $first->id, (string) $second->id]])
            ->assertOk();
        $this->assertSame($expected, $this->positions());

        // Repeating the same complete order is harmless.
        $this->postJson($url, ['ids' => [$first->id, $second->id]])
            ->assertOk();
        $this->assertSame($expected, $this->positions());
    }

    public function test_foreign_and_trashed_rows_are_not_part_of_the_scoped_list(): void
    {
        $before = $this->positions();
        [$variantUrl, [$variant]] = $this->lists['product_variants'];
        [$sectionUrl, [$section]] = $this->lists['site_sections'];

        foreach (
            [
                [$variantUrl, [$variant->id, $this->foreignVariant->id]],
                [$sectionUrl, [$section->id, $this->foreignSection->id]],
                [$sectionUrl, [$section->id, $this->trashedSection->id]],
            ] as [$url, $ids]
        ) {
            $this->postJson($url, ['ids' => $ids])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('ids');
            $this->assertSame($before, $this->positions());
        }
    }

    public function test_stale_list_is_rejected_if_a_new_row_was_added(): void
    {
        [$url, [$first, $second]] = $this->lists['categories'];

        Category::create([
            'name' => 'New category',
            'slug' => 'reorder-new-category',
            'sort_order' => 9,
        ]);
        $before = $this->positions();

        $this->postJson($url, ['ids' => [$second->id, $first->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');
        $this->assertSame($before, $this->positions());
    }
}
