<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use App\Models\SubscriptionPayment;

class SubscriptionRenewalTest extends TestCase
{
    use RefreshDatabase;

    private function profile(): Profile
    {
        return User::factory()->create()->profile()->firstOrFail();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function createSubscription(Profile $profile, Carbon $startsAt, Carbon $endsAt): Subscription
    {
        return Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }

    private function renew(Profile $profile, int $months, User $admin, ?string $key = null, string $method = 'cash'): Subscription
    {
        return app(CardSubscriptionService::class)->renew(
            $profile,
            $months,
            $key ?? (string) Str::uuid(),
            $method,
            $admin->id
        );
    }

    public function test_active_subscription_keeps_remaining_time(): void
    {
        Carbon::setTestNow('2026-11-21 12:00:00');
        try {
            $profile = $this->profile();
            $admin = $this->admin();
            $this->createSubscription($profile, now()->subMonth(), now()->addDays(40));
            $renewal = $this->renew($profile, 12, $admin);

            $this->assertSame('2026-12-31 12:00:00', $renewal->starts_at->toDateTimeString());
            $this->assertSame('2027-12-31 12:00:00', $renewal->ends_at->toDateTimeString());
            $this->assertDatabaseCount('subscriptions', 2);
            $this->assertDatabaseHas('subscription_payments', [
                'subscription_id' => $renewal->id,
                'confirmed_by' => $admin->id,
                'payment_method' => 'cash',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_expired_subscription_starts_from_now(): void
    {
        Carbon::setTestNow('2026-11-21 12:00:00');
        try {
            $profile = $this->profile();
            $admin = $this->admin();
            $this->createSubscription($profile, now()->subYear(), now()->subDay());
            $renewal = $this->renew($profile, 12, $admin);

            $this->assertSame('2026-11-21 12:00:00', $renewal->starts_at->toDateTimeString());
            $this->assertSame('2027-11-21 12:00:00', $renewal->ends_at->toDateTimeString());
            $this->assertDatabaseCount('subscription_payments', 1);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_one_month_renewal(): void
    {
        Carbon::setTestNow('2026-11-21 12:00:00');
        try {
            $profile = $this->profile();
            $admin = $this->admin();
            $renewal = $this->renew($profile, 1, $admin);

            $this->assertSame('renewal_month', $renewal->plan);
            $this->assertSame('2026-12-21 12:00:00', $renewal->ends_at->toDateTimeString());
            $this->assertDatabaseHas('subscription_payments', [
                'subscription_id' => $renewal->id,
                'confirmed_by' => $admin->id,
                'payment_method' => 'cash',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_second_renewal_extends_first_renewal(): void
    {
        Carbon::setTestNow('2026-11-21 12:00:00');
        try {
            $profile = $this->profile();
            $admin = $this->admin();
            $first = $this->renew($profile, 1, $admin);
            $second = $this->renew($profile, 1, $admin);

            $this->assertTrue($first->ends_at->equalTo($second->starts_at));
            $this->assertSame('2027-01-21 12:00:00', $second->ends_at->toDateTimeString());
            $this->assertDatabaseCount('subscriptions', 2);
            $this->assertDatabaseCount('subscription_payments', 2);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_invalid_renewal_period_is_rejected(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();
        try {
            $this->renew($profile, 6, $admin);
            $this->fail('Expected validation exception was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('months', $e->errors());
        }
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_same_idempotency_key_does_not_duplicate_renewal(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();
        $key = (string) Str::uuid();
        $first = $this->renew($profile, 12, $admin, $key);
        $second = $this->renew($profile, 12, $admin, $key);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->ends_at->toDateTimeString(), $second->ends_at->toDateTimeString());
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_same_key_cannot_be_reused_for_different_period(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();
        $key = (string) Str::uuid();
        $this->renew($profile, 12, $admin, $key);

        try {
            $this->renew($profile, 1, $admin, $key);
            $this->fail('Expected validation exception was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('idempotency_key', $e->errors());
        }

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_missing_payment_method_is_rejected(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();

        try {
            app(CardSubscriptionService::class)->renew($profile, 12, (string) Str::uuid(), null, $admin->id);
            $this->fail('Expected validation exception was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_method', $e->errors());
        }

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_missing_confirming_admin_is_rejected(): void
    {
        $profile = $this->profile();

        try {
            app(CardSubscriptionService::class)->renew($profile, 12, (string) Str::uuid(), 'cash', null);
            $this->fail('Expected validation exception was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_confirmed', $e->errors());
        }

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_bank_transfer_payment_is_recorded(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();
        $renewal = $this->renew($profile, 12, $admin, null, 'bank_transfer');

        $this->assertDatabaseHas('subscription_payments', [
            'subscription_id' => $renewal->id,
            'confirmed_by' => $admin->id,
            'payment_method' => 'bank_transfer',
        ]);
    }

    public function test_same_key_cannot_change_payment_method(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();
        $key = (string) Str::uuid();
        $this->renew($profile, 12, $admin, $key, 'cash');

        try {
            $this->renew($profile, 12, $admin, $key, 'bank_transfer');
            $this->fail('Expected validation exception was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('idempotency_key', $e->errors());
        }

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_same_key_cannot_be_used_for_another_profile(): void
    {
        $firstProfile = $this->profile();
        $secondProfile = $this->profile();
        $admin = $this->admin();
        $key = (string) Str::uuid();

        $this->renew($firstProfile, 12, $admin, $key);

        try {
            $this->renew($secondProfile, 12, $admin, $key);

            $this->fail('Expected validation exception.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'idempotency_key',
                $e->errors()
            );
        }

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);

        $this->assertDatabaseMissing('subscriptions', [
            'profile_id' => $secondProfile->id,
        ]);
    }

    public function test_same_key_cannot_change_confirming_admin(): void
    {
        $profile = $this->profile();
        $firstAdmin = $this->admin();
        $secondAdmin = $this->admin();
        $key = (string) Str::uuid();

        $renewal = $this->renew(
            $profile,
            12,
            $firstAdmin,
            $key
        );

        try {
            $this->renew($profile, 12, $secondAdmin, $key);

            $this->fail('Expected validation exception.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'idempotency_key',
                $e->errors()
            );
        }

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 1);

        $this->assertDatabaseHas('subscription_payments', [
            'subscription_id' => $renewal->id,
            'confirmed_by' => $firstAdmin->id,
        ]);
    }

    public function test_invalid_idempotency_key_is_rejected(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();

        try {
            $this->renew(
                $profile,
                12,
                $admin,
                'invalid-uuid'
            );

            $this->fail('Expected validation exception.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'idempotency_key',
                $e->errors()
            );
        }

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_renewal_period_rejects_invalid_months(): void
    {
        $profile = $this->profile();

        try {
            app(CardSubscriptionService::class)
                ->renewalPeriod($profile, 6);

            $this->fail('Expected validation exception.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'months',
                $e->errors()
            );
        }

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_renewal_rolls_back_when_payment_fails(): void
    {
        $profile = $this->profile();
        $admin = $this->admin();

        $originalDispatcher = SubscriptionPayment::getEventDispatcher();

        $dispatcher = clone $originalDispatcher;

        SubscriptionPayment::setEventDispatcher($dispatcher);

        try {
            SubscriptionPayment::creating(function () {
                throw new \RuntimeException(
                    'Simulated payment failure'
                );
            });

            try {
                $this->renew($profile, 12, $admin);

                $this->fail('Expected payment failure.');
            } catch (\RuntimeException $e) {
                $this->assertSame(
                    'Simulated payment failure',
                    $e->getMessage()
                );
            }
        } finally {
            SubscriptionPayment::setEventDispatcher(
                $originalDispatcher
            );
        }

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_monthly_renewal_handles_end_of_month(): void
    {
        Carbon::setTestNow('2027-01-31 12:00:00');

        try {
            $profile = $this->profile();
            $admin = $this->admin();

            $renewal = $this->renew($profile, 1, $admin);

            $this->assertSame(
                '2027-01-31 12:00:00',
                $renewal->starts_at->toDateTimeString()
            );

            $this->assertSame(
                '2027-02-28 12:00:00',
                $renewal->ends_at->toDateTimeString()
            );

            $this->assertDatabaseCount('subscriptions', 1);
            $this->assertDatabaseCount('subscription_payments', 1);
        } finally {
            Carbon::setTestNow();
        }
    }
}
