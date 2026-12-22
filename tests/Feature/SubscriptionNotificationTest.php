<?php

namespace Tests\Feature;

use App\Mail\SubscriptionExpirationMail;
use App\Models\Profile;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionNotificationService;
use App\Services\Subscriptions\SubscriptionNotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SubscriptionNotificationTest extends TestCase
{
    use RefreshDatabase;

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

    private function profile(): Profile
    {
        return User::factory()->create()->profile()->firstOrFail();
    }

    private function createSubscription(
        Profile $profile,
        Carbon $startsAt,
        Carbon $endsAt
    ): Subscription {
        return Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }

    private function generate(): int
    {
        return app(SubscriptionNotificationService::class)->generate();
    }

    private function assertNotifications(
        Subscription $subscription,
        int $daysBefore
    ): void {
        foreach (['email', 'admin'] as $channel) {
            $this->assertDatabaseHas('subscription_notifications', [
                'profile_id' => $subscription->profile_id,
                'subscription_id' => $subscription->id,
                'days_before' => $daysBefore,
                'channel' => $channel,
                'status' => 'pending',
                'sent_at' => null,
            ]);
        }
    }

    public function test_creates_notifications_30_days_before_expiration(): void
    {
        $profile = $this->profile();

        $subscription = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(30)
        );

        $this->assertSame(2, $this->generate());

        $this->assertNotifications($subscription, 30);

        $this->assertDatabaseCount('subscription_notifications', 2);
    }

    public function test_creates_notifications_7_days_before_expiration(): void
    {
        $profile = $this->profile();

        $subscription = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(7)
        );

        $this->assertSame(2, $this->generate());

        $this->assertNotifications($subscription, 7);

        $this->assertDatabaseCount('subscription_notifications', 2);
    }

    public function test_creates_notifications_1_day_before_expiration(): void
    {
        $profile = $this->profile();

        $subscription = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDay()
        );

        $this->assertSame(2, $this->generate());

        $this->assertNotifications($subscription, 1);

        $this->assertDatabaseCount('subscription_notifications', 2);
    }

    public function test_generation_and_sending_agree_when_expiration_crosses_sofia_midnight(): void
    {
        Mail::fake();

        $profile = $this->profile();

        // 23 декември 22:30 UTC е 24 декември 00:30 в София.
        // От 24 ноември до 24 декември има 30 календарни дни.
        $subscription = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            Carbon::parse('2026-12-23 22:30:00', 'UTC')
        );

        $this->assertSame(2, $this->generate());
        $this->assertNotifications($subscription, 30);

        $this->assertSame(
            1,
            app(SubscriptionNotificationSender::class)->sendPending()
        );

        Mail::assertSent(
            SubscriptionExpirationMail::class,
            fn ($mail) => $mail->daysRemaining === 30
                && $mail->expirationDate === '24.12.2026 г. в 00:30 ч.'
        );

        $this->assertDatabaseHas('subscription_notifications', [
            'subscription_id' => $subscription->id,
            'channel' => 'email',
            'status' => 'sent',
        ]);
    }

    public function test_generation_uses_current_calendar_date_in_sofia(): void
    {
        Carbon::setTestNow(
            Carbon::parse('2026-11-24 22:30:00', 'UTC')
        );

        $subscription = $this->createSubscription(
            $this->profile(),
            now()->subMonths(11),
            Carbon::parse('2026-12-02 10:00:00', 'UTC')
        );

        // В София вече е 25 ноември, следователно остават 7 дни.
        $this->assertSame(2, $this->generate());
        $this->assertNotifications($subscription, 7);
    }

    public function test_does_not_duplicate_notifications(): void
    {
        $profile = $this->profile();

        $subscription = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(7)
        );

        $this->assertSame(2, $this->generate());
        $this->assertSame(0, $this->generate());
        $this->assertSame(0, $this->generate());

        $this->assertNotifications($subscription, 7);

        $this->assertDatabaseCount('subscription_notifications', 2);
    }

    public function test_ignores_expired_subscriptions(): void
    {
        $profile = $this->profile();

        $this->createSubscription(
            $profile,
            now()->subYear(),
            now()->subDay()
        );

        $this->assertSame(0, $this->generate());

        $this->assertDatabaseCount('subscription_notifications', 0);
    }

    public function test_ignores_non_reminder_days(): void
    {
        $profile = $this->profile();

        $this->createSubscription(
            $profile,
            now()->subMonths(10),
            now()->addDays(60)
        );

        $this->assertSame(0, $this->generate());

        $this->assertDatabaseCount('subscription_notifications', 0);
    }

    public function test_ignores_profiles_without_subscriptions(): void
    {
        $this->profile();

        $this->assertSame(0, $this->generate());

        $this->assertDatabaseCount('subscription_notifications', 0);
    }

    public function test_ignores_future_subscriptions(): void
    {
        $profile = $this->profile();

        $this->createSubscription(
            $profile,
            now()->addDay(),
            now()->addDays(30)
        );

        $this->assertSame(0, $this->generate());

        $this->assertDatabaseCount('subscription_notifications', 0);
    }

    public function test_uses_effective_expiration_after_renewal(): void
    {
        $profile = $this->profile();

        $first = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(7)
        );

        $renewal = $this->createSubscription(
            $profile,
            $first->ends_at->copy(),
            now()->addDays(30)
        );

        $this->assertSame(2, $this->generate());

        $this->assertNotifications($renewal, 30);

        $this->assertDatabaseMissing('subscription_notifications', [
            'subscription_id' => $first->id,
        ]);

        $this->assertDatabaseCount('subscription_notifications', 2);
    }

    public function test_does_not_notify_when_subscription_is_already_extended(): void
    {
        $profile = $this->profile();

        $first = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(7)
        );

        $this->createSubscription(
            $profile,
            $first->ends_at->copy(),
            now()->addYear()
        );

        $this->assertSame(0, $this->generate());

        $this->assertDatabaseCount('subscription_notifications', 0);
    }

    public function test_creates_separate_notifications_for_each_reminder_day(): void
    {
        $profile = $this->profile();

        $subscription = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(30)
        );

        $this->assertSame(2, $this->generate());
        $this->assertNotifications($subscription, 30);

        Carbon::setTestNow('2026-12-17 12:00:00');

        $this->assertSame(2, $this->generate());
        $this->assertNotifications($subscription, 7);

        Carbon::setTestNow('2026-12-23 12:00:00');

        $this->assertSame(2, $this->generate());
        $this->assertNotifications($subscription, 1);

        $this->assertDatabaseCount('subscription_notifications', 6);
    }

    public function test_does_not_extend_coverage_across_a_gap(): void
    {
        $profile = $this->profile();

        $first = $this->createSubscription(
            $profile,
            now()->subMonths(11),
            now()->addDays(7)
        );

        $future = $this->createSubscription(
            $profile,
            now()->addDays(10),
            now()->addYear()
        );

        $this->assertSame(2, $this->generate());

        $this->assertNotifications($first, 7);

        $this->assertDatabaseMissing('subscription_notifications', [
            'subscription_id' => $future->id,
        ]);

        $this->assertDatabaseCount('subscription_notifications', 2);
    }
}
