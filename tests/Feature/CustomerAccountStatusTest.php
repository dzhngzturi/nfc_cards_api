<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Models\Order;

class CustomerAccountStatusTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    private function endpoint(User $user): string
    {
        return "/api/admin/users/{$user->id}/status";
    }

    public function test_admin_can_deactivate_customer(): void
    {
        $this->admin();

        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->patchJson($this->endpoint($customer), [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('user.is_active', false);

        $this->assertFalse($customer->fresh()->is_active);
    }

    public function test_admin_can_reactivate_customer(): void
    {
        $this->admin();

        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => false,
        ]);

        $this->patchJson($this->endpoint($customer), [
            'is_active' => true,
        ])->assertOk()
            ->assertJsonPath('user.is_active', true);

        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_deactivation_revokes_customer_tokens(): void
    {
        $this->admin();

        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $customer->createToken('first-token');
        $customer->createToken('second-token');

        $this->assertSame(2, $customer->tokens()->count());

        $this->patchJson($this->endpoint($customer), [
            'is_active' => false,
        ])->assertOk();

        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_admin_cannot_change_administrator_status(): void
    {
        $this->admin();

        $administrator = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->patchJson($this->endpoint($administrator), [
            'is_active' => false,
        ])->assertForbidden();

        $this->assertTrue($administrator->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = $this->admin();

        $this->patchJson($this->endpoint($admin), [
            'is_active' => false,
        ])->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_customer_status_requires_boolean_value(): void
    {
        $this->admin();

        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->patchJson($this->endpoint($customer), [
            'is_active' => 'invalid',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_customer_status_is_required(): void
    {
        $this->admin();

        $customer = User::factory()->create([
            'role' => 'user',
        ]);

        $this->patchJson($this->endpoint($customer), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
    }

    public function test_guest_cannot_change_customer_status(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
        ]);

        $this->patchJson($this->endpoint($customer), [
            'is_active' => false,
        ])->assertUnauthorized();
    }

    public function test_regular_customer_cannot_change_customer_status(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        Sanctum::actingAs($customer);

        $this->patchJson($this->endpoint($customer), [
            'is_active' => false,
        ])->assertForbidden();

        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_inactive_customer_cannot_login(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => false,
        ]);

        $this->postJson('/api/login', [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_inactive_customer_cannot_access_authenticated_api(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => false,
        ]);

        Sanctum::actingAs($customer);

        $this->getJson('/api/cards')
            ->assertForbidden();
    }


    public function test_status_changes_preserve_order_history(): void
    {
        $this->admin();

        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'status' => 'completed',
            'payment_status' => 'paid',
            'total_cents' => 5000,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
        ]);

        $original = $order->fresh()->getAttributes();

        $this->patchJson($this->endpoint($customer), [
            'is_active' => false,
        ])->assertOk();

        $this->assertFalse($customer->fresh()->is_active);

        $this->assertSame(
            $original,
            $order->fresh()->getAttributes()
        );

        $this->patchJson($this->endpoint($customer), [
            'is_active' => true,
        ])->assertOk();

        $this->assertTrue($customer->fresh()->is_active);

        $this->assertSame(
            $original,
            $order->fresh()->getAttributes()
        );

        $this->assertDatabaseCount('orders', 1);
    }


    public function test_revoked_bearer_token_remains_invalid_after_reactivation(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $customerToken = $customer
            ->createToken('customer-token')
            ->plainTextToken;

        $adminToken = $admin
            ->createToken('admin-token')
            ->plainTextToken;

        $this->app['auth']->forgetGuards();

        $this->withToken($customerToken)
            ->getJson('/api/cards')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)
            ->patchJson($this->endpoint($customer), [
                'is_active' => false,
            ])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($customerToken)
            ->getJson('/api/cards')
            ->assertUnauthorized();

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)
            ->patchJson($this->endpoint($customer), [
                'is_active' => true,
            ])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($customerToken)
            ->getJson('/api/cards')
            ->assertUnauthorized();

        $newToken = $customer->fresh()
            ->createToken('new-customer-token')
            ->plainTextToken;

        $this->app['auth']->forgetGuards();

        $this->withToken($newToken)
            ->getJson('/api/cards')
            ->assertOk();
    }
}
