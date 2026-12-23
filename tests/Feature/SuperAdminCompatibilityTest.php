<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SuperAdminCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_access_admin_users(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->getJson('/api/admin/users')->assertOk();
    }

    public function test_legacy_admin_cannot_modify_or_delete_super_admin(): void
    {
        $owner = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['permissions' => ['users.manage']])->save();
        Sanctum::actingAs($admin);
        $this->putJson('/api/admin/users/' . $owner->id, ['name' => 'Changed'])->assertForbidden();
        $this->deleteJson('/api/admin/users/' . $owner->id)->assertForbidden();
    }

    public function test_super_admin_cannot_create_staff_before_permissions_are_ready(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->postJson('/api/admin/users', ['name' => 'Staff', 'email' => 'staff@example.com', 'password' => 'SecurePassword123!', 'role' => 'admin'])->assertUnprocessable()->assertJsonValidationErrors('role');
    }
}
