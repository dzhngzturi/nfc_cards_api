<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Illuminate\Support\Str;

class AdminSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private string $endpoint = '/api/admin/subscriptions';

    public function test_guest_cannot_access_subscriptions(): void
    {
        $this->getJson($this->endpoint)
            ->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_subscriptions(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $this->getJson($this->endpoint)
            ->assertForbidden();
    }

    public function test_admin_can_list_subscriptions(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson($this->endpoint)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $profile->id)
            ->assertJsonPath(
                'data.0.subscriptions.0.plan',
                'included_year'
            );
    }

    public function test_admin_can_search_subscriptions(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        $profile->update([
            'full_name' => 'Subscription Search Customer',
        ]);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson(
            $this->endpoint . '?search=Subscription%20Search'
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $profile->id);
    }

    public function test_admin_sees_expired_subscription_status(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subYear(),
            'ends_at' => now()->subDay(),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson($this->endpoint)
            ->assertOk()
            ->assertJsonPath(
                'data.0.subscription_status',
                'expired'
            )
            ->assertJsonPath('data.0.days_remaining', 0);
    }

    public function test_admin_sees_expiring_soon_subscription(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        $profile->update(['is_public' => true]);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson($this->endpoint)
            ->assertOk()
            ->assertJsonPath(
                'data.0.subscription_status',
                'expiring_soon'
            )
            ->assertJsonPath('data.0.days_remaining', 10);
    }

    public function test_future_renewal_does_not_hide_current_active_status(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(40),
        ]);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'renewal_year',
            'status' => 'active',
            'starts_at' => now()->addDays(40),
            'ends_at' => now()->addDays(405),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson($this->endpoint)
            ->assertOk()
            ->assertJsonPath('data.0.subscription_status', 'active')
            ->assertJsonPath('data.0.days_remaining', 405);
    }


    public function test_guest_cannot_renew_subscription(): void
    {
        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        $this->postJson(
            "/api/admin/subscriptions/{$profile->id}/renew",
            [
                'months' => 12,
                'idempotency_key' => (string) Str::uuid(),
                'payment_method' => 'cash',
                'payment_confirmed' => true,
            ]
        )->assertUnauthorized();

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_regular_user_cannot_renew_subscription(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
        ]);

        $profile = $customer->profile()->firstOrFail();

        Sanctum::actingAs($customer);

        $this->postJson(
            "/api/admin/subscriptions/{$profile->id}/renew",
            ['months' => 12]
        )->assertForbidden();

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_admin_can_renew_subscription(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Sanctum::actingAs($admin);

        $this->postJson(
            "/api/admin/subscriptions/{$profile->id}/renew",
            [
                'months' => 12,
                'idempotency_key' => (string) Str::uuid(),
                'payment_method' => 'cash',
                'payment_confirmed' => true,
            ]

        )
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath(
                'subscription.plan',
                'renewal_year'
            );

        $this->assertDatabaseHas('subscriptions', [
            'profile_id' => $profile->id,
            'plan' => 'renewal_year',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('subscription_payments', [
            'payment_method' => 'cash',
            'confirmed_by' => $admin->id,
        ]);
    }


    public function test_admin_cannot_renew_with_invalid_months(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Sanctum::actingAs($admin);

        $this->postJson(
            "/api/admin/subscriptions/{$profile->id}/renew",
            ['months' => 6]
        )->assertUnprocessable();

        $this->assertDatabaseCount('subscriptions', 0);
    }


    public function test_repeated_api_renewal_does_not_create_duplicate(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Sanctum::actingAs($admin);

        $payload = [
            'months' => 12,
            'idempotency_key' => (string) Str::uuid(),
            'payment_method' => 'cash',
            'payment_confirmed' => true,
        ];

        $url = "/api/admin/subscriptions/{$profile->id}/renew";

        $first = $this->postJson($url, $payload)
            ->assertCreated();

        $second = $this->postJson($url, $payload)
            ->assertCreated();

        $this->assertSame(
            $first->json('subscription.id'),
            $second->json('subscription.id')
        );

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);
    }


    public function test_renewal_requires_idempotency_key(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customer = User::factory()->create();
        $profile = $customer->profile()->firstOrFail();

        Sanctum::actingAs($admin);

        $this->postJson(
            "/api/admin/subscriptions/{$profile->id}/renew",
            ['months' => 12]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_same_key_cannot_renew_another_customer(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $firstCustomer = User::factory()->create();
        $secondCustomer = User::factory()->create();

        $firstProfile = $firstCustomer->profile()->firstOrFail();
        $secondProfile = $secondCustomer->profile()->firstOrFail();

        Sanctum::actingAs($admin);

        $key = (string) Str::uuid();

        $this->postJson(
            "/api/admin/subscriptions/{$firstProfile->id}/renew",
            [
                'months' => 12,
                'idempotency_key' => $key,
                'payment_method' => 'cash',
                'payment_confirmed' => true,
            ]
        )->assertCreated();

        $this->postJson(
            "/api/admin/subscriptions/{$secondProfile->id}/renew",
            [
                'months' => 12,
                'idempotency_key' => $key,
                'payment_method' => 'cash',
                'payment_confirmed' => true,
            ]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_payment_method_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $profile = User::factory()->create()->profile()->firstOrFail();
        Sanctum::actingAs($admin);

        $this->postJson("/api/admin/subscriptions/{$profile->id}/renew", [
            'months' => 12,
            'idempotency_key' => (string) Str::uuid(),
            'payment_confirmed' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['payment_method']);

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_payment_confirmation_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $profile = User::factory()->create()->profile()->firstOrFail();
        Sanctum::actingAs($admin);

        $this->postJson("/api/admin/subscriptions/{$profile->id}/renew", [
            'months' => 12,
            'idempotency_key' => (string) Str::uuid(),
            'payment_method' => 'cash',
            'payment_confirmed' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['payment_confirmed']);

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_admin_can_confirm_bank_transfer(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $profile = User::factory()->create()->profile()->firstOrFail();
        Sanctum::actingAs($admin);

        $this->postJson("/api/admin/subscriptions/{$profile->id}/renew", [
            'months' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'payment_method' => 'bank_transfer',
            'payment_confirmed' => true,
        ])->assertCreated()->assertJsonPath('subscription.plan', 'renewal_month');

        $this->assertDatabaseHas('subscription_payments', [
            'payment_method' => 'bank_transfer',
            'confirmed_by' => $admin->id,
        ]);
    }

    public function test_same_key_rejects_changed_payment_details(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $profile = User::factory()->create()->profile()->firstOrFail();
        Sanctum::actingAs($admin);
        $url = "/api/admin/subscriptions/{$profile->id}/renew";
        $payload = [
            'months' => 12,
            'idempotency_key' => (string) Str::uuid(),
            'payment_method' => 'cash',
            'payment_confirmed' => true,
        ];

        $this->postJson($url, $payload)->assertCreated();
        $payload['payment_method'] = 'bank_transfer';
        $this->postJson($url, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);
    }
    public function test_admin_sees_customer_without_subscription(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $profile = User::factory()->create(['role' => 'user'])->profile()->firstOrFail();
        Sanctum::actingAs($admin);

        $this->getJson($this->endpoint)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $profile->id)
            ->assertJsonPath('data.0.subscription_status', 'not_activated')
            ->assertJsonPath('data.0.subscription_summary.is_active', false)
            ->assertJsonPath('data.0.can_activate_included_year', false)
            ->assertJsonPath('data.0.activation_card_id', null)
            ->assertJsonCount(0, 'data.0.subscriptions');
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_admin_sees_activation_option_for_legacy_active_card(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customer = User::factory()->create(['role' => 'user']);
        $profile = $customer->profile()->firstOrFail();
        $card = \App\Models\Card::create([
            'user_id' => $customer->id,
            'profile_id' => $profile->id,
            'uid' => 'LEGACY-ACTIVATION-TEST',
            'status' => 'active',
        ]);
        Sanctum::actingAs($admin);

        $this->getJson($this->endpoint)
            ->assertOk()
            ->assertJsonPath('data.0.id', $profile->id)
            ->assertJsonPath('data.0.can_activate_included_year', true)
            ->assertJsonPath('data.0.activation_card_id', $card->id);
        $this->assertDatabaseCount('subscriptions', 0);
    }
}
