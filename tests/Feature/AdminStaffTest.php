<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Models\User;

class AdminStaffTest extends TestCase
{
    use RefreshDatabase;
    private function owner(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
    }
    public function test_owner_creates_staff_with_selected_permissions(): void
    {
        $this->owner();
        $this->postJson('/api/admin/staff', ['name' => 'Staff', 'email' => 'staff@example.com', 'password' => 'StrongPassword123', 'permissions' => ['cards.manage']])->assertCreated()->assertJsonPath('staff.role', 'admin')->assertJsonPath('staff.permissions.0', 'cards.manage')->assertJsonPath('staff.is_active', true);
    }
    public function test_admin_cannot_manage_staff(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['permissions' => ['users.manage']])->save();
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/staff')->assertForbidden();
        $this->patchJson('/api/admin/staff/' . $admin->id . '/permissions', ['permissions' => []])->assertForbidden();
    }
    public function test_owner_cannot_modify_super_admin_as_staff(): void
    {
        $this->owner();
        $target = User::factory()->create(['role' => 'super_admin']);
        $this->patchJson('/api/admin/staff/' . $target->id . '/status', ['is_active' => false])->assertForbidden();
        $this->deleteJson('/api/admin/staff/' . $target->id)->assertForbidden();
    }
    public function test_unknown_permission_is_rejected(): void
    {
        $this->owner();
        $staff = User::factory()->create(['role' => 'admin']);
        $this->patchJson('/api/admin/staff/' . $staff->id . '/permissions', ['permissions' => ['unknown']])->assertUnprocessable();
    }
    public function test_disabling_staff_revokes_tokens_and_preserves_permissions(): void
    {
        $this->owner();
        $staff = User::factory()->create(['role' => 'admin']);
        $staff->forceFill(['permissions' => ['cards.manage']])->save();
        $staff->createToken('test');
        $this->patchJson('/api/admin/staff/' . $staff->id . '/status', ['is_active' => false])->assertOk();
        $this->assertFalse($staff->refresh()->is_active);
        $this->assertSame(['cards.manage'], $staff->permissions);
        $this->assertSame(0, $staff->tokens()->count());
        Sanctum::actingAs($staff);
        $this->getJson('/api/me')->assertForbidden();
    }
    public function test_disabled_staff_cannot_login(): void
    {
        $staff = User::factory()->create(['role' => 'admin', 'password' => 'StrongPassword123']);
        $staff->forceFill(['is_active' => false])->save();
        $this->postJson('/api/login', ['email' => $staff->email, 'password' => 'StrongPassword123'])->assertUnprocessable();
    }
    public function test_customer_list_excludes_staff(): void
    {
        $this->owner();
        User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'user']);
        $this->getJson('/api/admin/users')->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', $client->id);
    }
    public function test_active_staff_cannot_be_deleted(): void
    {
        $this->owner();
        $staff = User::factory()->create(['role' => 'admin']);
        $this->deleteJson('/api/admin/staff/' . $staff->id)->assertStatus(409);
        $this->patchJson('/api/admin/staff/' . $staff->id . '/status', ['is_active' => false])->assertOk();
        $this->deleteJson('/api/admin/staff/' . $staff->id)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
    }
}
