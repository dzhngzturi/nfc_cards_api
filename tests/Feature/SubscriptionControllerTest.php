<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SubscriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/dashboard/subscription';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createSubscription(
        Profile $profile,
        Carbon $startsAt,
        Carbon $endsAt,
        string $plan = 'included_year'
    ): Subscription {
        return Subscription::create([
            'profile_id' => $profile->id,
            'plan' => $plan,
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }

    private function assertNotActivated(User $user): void
    {
        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertExactJson([
                'status' => 'not_activated',
                'plan' => null,
                'starts_at' => null,
                'ends_at' => null,
                'days_remaining' => 0,
                'is_active' => false,
            ]);
    }

    public function test_guest_cannot_access_subscription(): void
    {
        $this->getJson(self::ENDPOINT)
            ->assertUnauthorized();
    }

    public function test_user_without_profile(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $user->profile()->delete();

        $this->assertNotActivated($user);
    }

    public function test_user_without_subscription(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->assertNotActivated($user);
    }

    public function test_active_yearly_subscription(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $subscription = $this->createSubscription(
            $profile,
            now(),
            now()->addYear()
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'active',
                'plan' => 'included_year',
                'starts_at' => $subscription->starts_at->toJSON(),
                'ends_at' => $subscription->ends_at->toJSON(),
                'days_remaining' => 365,
                'is_active' => true,
            ]);
    }

    public function test_active_monthly_subscription(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $subscription = $this->createSubscription(
            $profile,
            now(),
            now()->addMonth(),
            'renewal_month'
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'active',
                'plan' => 'renewal_month',
                'ends_at' => $subscription->ends_at->toJSON(),
                'days_remaining' => 30,
                'is_active' => true,
            ]);
    }

    public function test_expired_subscription(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $subscription = $this->createSubscription(
            $profile,
            now()->subYear(),
            now()->subDay()
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'expired',
                'plan' => 'included_year',
                'ends_at' => $subscription->ends_at->toJSON(),
                'days_remaining' => 0,
                'is_active' => false,
            ]);
    }

    public function test_contiguous_renewals_extend_effective_expiration(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $current = $this->createSubscription(
            $profile,
            now()->subMonth(),
            now()->addDays(10)
        );

        $renewal = $this->createSubscription(
            $profile,
            $current->ends_at->copy(),
            $current->ends_at->copy()->addDays(30),
            'renewal_month'
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'active',
                'plan' => 'included_year',
                'starts_at' => $current->starts_at->toJSON(),
                'ends_at' => $renewal->ends_at->toJSON(),
                'days_remaining' => 40,
                'is_active' => true,
            ]);
    }

    public function test_future_subscription_is_not_active(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $this->createSubscription(
            $profile,
            now()->addDay(),
            now()->addYear()
        );

        $this->assertNotActivated($user);
    }

    public function test_subscription_gap_does_not_extend_expiration(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $current = $this->createSubscription(
            $profile,
            now()->subMonth(),
            now()->addDays(10)
        );

        $this->createSubscription(
            $profile,
            now()->addDays(15),
            now()->addDays(45),
            'renewal_month'
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'active',
                'ends_at' => $current->ends_at->toJSON(),
                'days_remaining' => 10,
                'is_active' => true,
            ]);
    }

    public function test_user_cannot_access_another_users_subscription(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        /** @var User $otherUser */
        $otherUser = User::factory()->create();

        $otherProfile = $otherUser->profile()->firstOrFail();

        $this->createSubscription(
            $otherProfile,
            now(),
            now()->addYear()
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT . '?' . http_build_query([
                'profile_id' => $otherProfile->id,
                'user_id' => $otherUser->id,
            ]))
            ->assertOk()
            ->assertExactJson([
                'status' => 'not_activated',
                'plan' => null,
                'starts_at' => null,
                'ends_at' => null,
                'days_remaining' => 0,
                'is_active' => false,
            ]);
    }

    public function test_subscription_expires_at_exact_end_time(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $this->createSubscription(
            $profile,
            now()->subYear(),
            now()
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'expired',
                'days_remaining' => 0,
                'is_active' => false,
            ]);
    }

    public function test_remaining_days_are_rounded_up(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $this->createSubscription(
            $profile,
            now()->subMonth(),
            now()->addHours(3)
        );

        $this->actingAs($user, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJson([
                'status' => 'active',
                'days_remaining' => 1,
                'is_active' => true,
            ]);
    }
}
