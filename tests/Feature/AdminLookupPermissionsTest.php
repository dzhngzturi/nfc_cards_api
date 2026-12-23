<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminLookupPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, array $permissions = [], bool $active = true): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->forceFill([
            'permissions' => $permissions,
            'is_active' => $active,
        ])->save();

        return $user;
    }

    public static function lookupPermissions(): array
    {
        return [
            'customer even with permissions' => ['user', AdminPermissions::ALL, true, 403, 403],
            'staff without permissions' => ['admin', [], true, 403, 403],
            'products only' => ['admin', ['products.manage'], true, 200, 403],
            'categories only' => ['admin', ['categories.manage'], true, 403, 403],
            'cards only' => ['admin', ['cards.manage'], true, 403, 403],
            'subscriptions only' => ['admin', ['subscriptions.manage'], true, 403, 403],
            'card creation permissions' => ['admin', ['cards.manage', 'subscriptions.manage'], true, 403, 200],
            'users only' => ['admin', ['users.manage'], true, 403, 403],
            'all staff permissions' => ['admin', AdminPermissions::ALL, true, 200, 200],
            'super admin' => ['super_admin', [], true, 200, 200],
            'disabled super admin' => ['super_admin', [], false, 403, 403],
            'disabled staff' => ['admin', AdminPermissions::ALL, false, 403, 403],
        ];
    }

    #[DataProvider('lookupPermissions')]
    public function test_lookup_endpoints_match_their_required_permissions(
        string $role,
        array $permissions,
        bool $active,
        int $categoryStatus,
        int $ownerStatus
    ): void {
        Sanctum::actingAs($this->account($role, $permissions, $active));

        $this->getJson('/api/admin/products/category-options')->assertStatus($categoryStatus);
        $this->getJson('/api/admin/cards/owner-options')->assertStatus($ownerStatus);
    }

    public function test_guests_cannot_access_either_lookup(): void
    {
        $this->getJson('/api/admin/products/category-options')->assertUnauthorized();
        $this->getJson('/api/admin/cards/owner-options')->assertUnauthorized();
    }

    public function test_product_staff_can_select_all_categories_but_cannot_manage_categories(): void
    {
        $active = Category::create([
            'name' => 'Active category',
            'slug' => 'active-lookup',
            'is_active' => true,
            'sort_order' => 20,
        ]);
        $inactive = Category::create([
            'name' => 'Inactive category',
            'slug' => 'inactive-lookup',
            'is_active' => false,
            'sort_order' => 10,
        ]);

        Sanctum::actingAs($this->account('admin', ['products.manage']));

        $this->getJson('/api/admin/products/category-options')
            ->assertOk()
            ->assertExactJson([
                ['id' => $inactive->id, 'name' => $inactive->name],
                ['id' => $active->id, 'name' => $active->name],
            ]);
        $this->getJson('/api/admin/products')->assertOk();
        $this->postJson('/api/admin/products', [
            'name' => 'Lookup product',
            'slug' => 'lookup-product',
            'price_cents' => 1000,
            'type' => 'single_card',
            'category_id' => $active->id,
        ])->assertCreated()->assertJsonPath('category_id', $active->id);
        $this->getJson('/api/admin/categories')->assertForbidden();
        $this->getJson('/api/admin/categories/' . $active->id)->assertForbidden();
        $this->postJson('/api/admin/categories', [])->assertForbidden();
        $this->patchJson('/api/admin/categories/' . $active->id, ['name' => 'Changed'])->assertForbidden();
        $this->deleteJson('/api/admin/categories/' . $active->id)->assertForbidden();
        $this->postJson('/api/admin/categories/reorder', ['ids' => [$active->id, $inactive->id]])->assertForbidden();
        $this->assertSame('Active category', $active->fresh()->name);
    }

    public function test_card_staff_can_select_customers_without_gaining_user_management_or_email_access(): void
    {
        $first = $this->account('user');
        $second = $this->account('user', [], false);
        $this->account('super_admin');
        Sanctum::actingAs($this->account('admin', ['cards.manage', 'subscriptions.manage']));

        $this->getJson('/api/admin/cards/owner-options')
            ->assertOk()
            ->assertExactJson([
                ['id' => $first->id, 'name' => $first->name],
                ['id' => $second->id, 'name' => $second->name],
            ]);

        $this->getJson('/api/admin/cards')->assertOk();
        $this->postJson('/api/admin/cards', [
            'user_id' => $first->id,
            'uid' => 'lookup-permission-card',
            'status' => 'inactive',
        ])->assertCreated()->assertJsonPath('user_id', $first->id);
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->postJson('/api/admin/users', [])->assertForbidden();
        $this->putJson('/api/admin/users/' . $first->id, ['name' => 'Changed'])->assertForbidden();
        $this->patchJson('/api/admin/users/' . $first->id . '/status', ['is_active' => false])->assertForbidden();
        $this->deleteJson('/api/admin/users/' . $first->id)->assertForbidden();
        $this->assertTrue($first->fresh()->is_active);
    }

    public function test_staff_with_user_management_can_also_see_customer_email_in_the_selector(): void
    {
        $customer = $this->account('user');
        $this->account('super_admin');
        Sanctum::actingAs($this->account('admin', ['cards.manage', 'subscriptions.manage', 'users.manage']));

        $this->getJson('/api/admin/cards/owner-options')
            ->assertOk()
            ->assertExactJson([['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email]]);
    }

    public function test_super_admin_can_select_customers_with_email_but_no_unneeded_fields(): void
    {
        $customer = $this->account('user');
        Sanctum::actingAs($this->account('super_admin'));

        $this->getJson('/api/admin/cards/owner-options')
            ->assertOk()
            ->assertExactJson([['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email]]);
    }
}
