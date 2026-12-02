<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PermissionMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/api/test-permission/cards', fn() => response()->json(['ok' => true]))
            ->middleware(['auth:sanctum', 'permission:cards.manage']);
        Route::get('/api/test-permission/unknown', fn() => response()->json(['ok' => true]))
            ->middleware(['auth:sanctum', 'permission:unknown.permission']);
    }

    public function test_super_admin_can_access_known_permission(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->getJson('/api/test-permission/cards')->assertOk()->assertJson(['ok' => true]);
    }

    public function test_admin_with_permission_can_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->permissions = ['cards.manage'];
        $admin->save();
        Sanctum::actingAs($admin);
        $this->getJson('/api/test-permission/cards')->assertOk();
    }

    public function test_admin_without_required_permission_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->permissions = ['users.manage'];
        $admin->save();
        Sanctum::actingAs($admin);
        $this->getJson('/api/test-permission/cards')->assertForbidden();
    }

    public function test_customer_is_forbidden_even_with_assigned_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->permissions = ['cards.manage'];
        $user->save();
        Sanctum::actingAs($user);
        $this->getJson('/api/test-permission/cards')->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->getJson('/api/test-permission/cards')->assertUnauthorized();
    }

    public function test_unknown_permission_is_forbidden_even_for_super_admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->getJson('/api/test-permission/unknown')->assertForbidden();
    }
}
