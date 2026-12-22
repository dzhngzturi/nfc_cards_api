<?php

namespace Tests\Feature;

use App\Http\Middleware\MediaUploadPermissionMiddleware;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRoutePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $permissions): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $user->forceFill(['permissions' => $permissions])->save();
        Sanctum::actingAs($user);
    }

    public function test_staff_without_permissions_cannot_list_clients(): void
    {
        $this->staff([]);
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_staff_with_users_permission_can_list_clients_but_not_cards(): void
    {
        $this->staff(['users.manage']);
        $this->getJson('/api/admin/users')->assertOk();
        $this->getJson('/api/admin/cards')->assertForbidden();
    }

    public function test_payment_settings_are_owner_only(): void
    {
        $this->staff(AdminPermissions::ALL);
        $this->getJson('/api/admin/payment-settings')->assertForbidden();
        $this->putJson('/api/admin/payment-settings', [])->assertForbidden();
    }

    public function test_card_creation_requires_subscription_permission(): void
    {
        $this->staff(['cards.manage']);
        $this->postJson('/api/admin/cards', [])->assertForbidden();
    }

    public function test_every_admin_route_has_an_explicit_permission_or_owner_guard(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/admin/')) continue;
            $guards = $route->gatherMiddleware();
            if ($route->uri() === 'api/admin/site/media' && $route->methods() === ['POST']) {
                // Shared media endpoint authorizes the exact upload purpose.
                $this->assertContains(MediaUploadPermissionMiddleware::class, $guards);
                continue;
            }

            $this->assertTrue(in_array('super_admin', $guards, true) || count(array_filter($guards, fn($guard) => is_string($guard) && str_starts_with($guard, 'permission:'))) > 0, $route->uri());
        }
    }
}
