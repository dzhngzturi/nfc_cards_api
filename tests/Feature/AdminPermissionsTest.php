<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_has_all_defined_permissions(): void
    {
        $owner = User::factory()->create(['role' => 'super_admin']);
        foreach (AdminPermissions::ALL as $permission) {
            $this->assertTrue($owner->hasPermission($permission));
        }
        $this->assertFalse($owner->hasPermission('unknown.permission'));
    }

    public function test_admin_without_permissions_has_none(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (AdminPermissions::ALL as $permission) {
            $this->assertFalse($admin->hasPermission($permission));
        }
    }

    public function test_admin_has_only_assigned_known_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->permissions = ['cards.manage', 'unknown.permission'];
        $admin->save();
        $admin->refresh();
        $this->assertTrue($admin->hasPermission('cards.manage'));
        $this->assertFalse($admin->hasPermission('payments.confirm'));
        $this->assertFalse($admin->hasPermission('unknown.permission'));
    }

    public function test_customer_cannot_gain_admin_permissions(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->permissions = AdminPermissions::ALL;
        $user->save();
        foreach (AdminPermissions::ALL as $permission) {
            $this->assertFalse($user->hasPermission($permission));
        }
    }

    public function test_permissions_are_not_mass_assignable(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->assertFalse($admin->isFillable('permissions'));
    }
}
