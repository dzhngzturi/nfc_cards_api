<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Models\Product;
use Illuminate\Database\QueryException;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_can_see_only_active_categories(): void
    {
        Category::create([
            'name' => 'NFC Cards',
            'slug' => 'nfc-cards',
            'is_active' => true,
        ]);

        Category::create([
            'name' => 'Hidden',
            'slug' => 'hidden',
            'is_active' => false,
        ]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.slug', 'nfc-cards');
    }

    public function test_guest_cannot_manage_categories(): void
    {
        $this->postJson('/api/admin/categories', [
            'name' => 'NFC Cards',
        ])->assertUnauthorized();
    }

    public function test_admin_can_create_category(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/categories', [
            'name' => 'NFC Cards',
        ])
            ->assertCreated()
            ->assertJsonPath('slug', 'nfc-cards');

        $this->assertDatabaseHas('categories', [
            'slug' => 'nfc-cards',
        ]);
    }

    public function test_regular_user_cannot_create_category(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/admin/categories', [
            'name' => 'NFC Cards',
        ])->assertForbidden();
    }

    public function test_admin_can_update_category(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => 'super_admin',
        ]));

        $category = Category::create([
            'name' => 'Old Name',
            'slug' => 'old-name',
        ]);

        $this->patchJson("/api/admin/categories/{$category->id}", [
            'name' => 'New Name',
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('name', 'New Name')
            ->assertJsonPath('is_active', false);
    }

    public function test_admin_can_delete_category(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => 'super_admin',
        ]));

        $category = Category::create([
            'name' => 'NFC Cards',
            'slug' => 'nfc-cards',
        ]);

        $this->deleteJson("/api/admin/categories/{$category->id}")
            ->assertOk();

        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_admin_can_reorder_categories(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => 'super_admin',
        ]));

        $first = Category::create([
            'name' => 'First',
            'slug' => 'first',
        ]);

        $second = Category::create([
            'name' => 'Second',
            'slug' => 'second',
        ]);

        $this->postJson('/api/admin/categories/reorder', [
            'ids' => [$second->id, $first->id],
        ])->assertOk();

        $this->assertDatabaseHas('categories', [
            'id' => $second->id,
            'sort_order' => 0,
        ]);

        $this->assertDatabaseHas('categories', [
            'id' => $first->id,
            'sort_order' => 1,
        ]);
    }

    public function test_admin_cannot_delete_category_with_active_products(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => 'super_admin',
        ]));

        $category = Category::create([
            'name' => 'NFC Cards',
            'slug' => 'nfc-cards',
        ]);

        $product = Product::create([
            'name' => 'NFC Card',
            'slug' => 'nfc-card',
            'price_cents' => 2900,
            'category_id' => $category->id,
            'is_active' => true,
        ]);

        $this->deleteJson("/api/admin/categories/{$category->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_admin_cannot_delete_category_with_inactive_products(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => 'super_admin',
        ]));

        $category = Category::create([
            'name' => 'NFC Cards',
            'slug' => 'nfc-cards',
        ]);

        $product = Product::create([
            'name' => 'Inactive NFC Card',
            'slug' => 'inactive-nfc-card',
            'price_cents' => 2900,
            'category_id' => $category->id,
            'is_active' => false,
        ]);

        $this->deleteJson("/api/admin/categories/{$category->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_admin_can_delete_category_after_products_are_moved(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => 'super_admin',
        ]));

        $oldCategory = Category::create([
            'name' => 'Old Category',
            'slug' => 'old-category',
        ]);

        $newCategory = Category::create([
            'name' => 'New Category',
            'slug' => 'new-category',
        ]);

        $product = Product::create([
            'name' => 'NFC Card',
            'slug' => 'nfc-card',
            'price_cents' => 2900,
            'category_id' => $oldCategory->id,
            'is_active' => true,
        ]);

        $product->update([
            'category_id' => $newCategory->id,
        ]);

        $this->deleteJson("/api/admin/categories/{$oldCategory->id}")
            ->assertOk();

        $this->assertDatabaseMissing('categories', [
            'id' => $oldCategory->id,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $newCategory->id,
        ]);
    }

    public function test_database_prevents_deleting_category_with_products(): void
    {
        $category = Category::create([
            'name' => 'Protected Category',
            'slug' => 'protected-category',
        ]);

        Product::create([
            'name' => 'NFC Card',
            'slug' => 'nfc-card',
            'price_cents' => 2900,
            'category_id' => $category->id,
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);

        $category->delete();
    }
}
