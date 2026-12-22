<?php

namespace Tests\Feature;

use App\Mail\SubscriptionExpirationMail;
use App\Models\Profile;
use App\Models\Subscription;
use App\Models\SubscriptionNotification;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionNotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class SubscriptionNotificationSenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 12:00:00');

        Mail::fake();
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
        int $days = 30
    ): Subscription {
        return Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subMonths(11),
            'ends_at' => now()->addDays($days),
        ]);
    }

    private function createNotification(
        Subscription $subscription,
        int $days = 30,
        string $channel = 'email',
        string $status = 'pending'
    ): SubscriptionNotification {
        return SubscriptionNotification::create([
            'profile_id' => $subscription->profile_id,
            'subscription_id' => $subscription->id,
            'days_before' => $days,
            'channel' => $channel,
            'status' => $status,
            'scheduled_for' => now(),
        ]);
    }

    private function sender(): SubscriptionNotificationSender
    {
        return app(SubscriptionNotificationSender::class);
    }

    public function test_sends_pending_email_notification(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        $this->assertSame(1, $this->sender()->sendPending());

        Mail::assertSent(
            SubscriptionExpirationMail::class,
            function ($mail) use ($profile) {
                return $mail->hasTo($profile->user->email)
                    && $mail->daysRemaining === 30;
            }
        );

        $notification->refresh();

        $this->assertSame('sent', $notification->status);
        $this->assertNotNull($notification->sent_at);
        $this->assertNull($notification->error_message);
    }

    public function test_does_not_send_same_notification_twice(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);

        $this->createNotification($subscription);

        $this->assertSame(1, $this->sender()->sendPending());
        $this->assertSame(0, $this->sender()->sendPending());

        Mail::assertSent(SubscriptionExpirationMail::class, 1);
    }

    public function test_cancels_notification_after_renewal(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);

        $notification = $this->createNotification($subscription);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'renewal_year',
            'status' => 'active',
            'starts_at' => $subscription->ends_at->copy(),
            'ends_at' => $subscription->ends_at->copy()->addYear(),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame(
            'cancelled',
            $notification->fresh()->status
        );

        Mail::assertNothingSent();
    }

    public function test_cancels_notification_for_expired_subscription(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile, -1);

        $notification = $this->createNotification($subscription);

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame(
            'cancelled',
            $notification->fresh()->status
        );

        Mail::assertNothingSent();
    }

    public function test_ignores_admin_notifications(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);

        $notification = $this->createNotification(
            $subscription,
            30,
            'admin'
        );

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame(
            'pending',
            $notification->fresh()->status
        );

        Mail::assertNothingSent();
    }

    public function test_ignores_future_scheduled_notifications(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);

        $notification = $this->createNotification($subscription);

        $notification->update([
            'scheduled_for' => now()->addHour(),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame(
            'pending',
            $notification->fresh()->status
        );

        Mail::assertNothingSent();
    }

    public function test_ignores_processing_notifications(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);

        $notification = $this->createNotification(
            $subscription,
            30,
            'email',
            'processing'
        );

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertFalse(
            $this->sender()->send($notification)
        );

        $this->assertSame(
            'processing',
            $notification->fresh()->status
        );

        Mail::assertNothingSent();
    }

    public function test_recovers_stale_processing_without_duplicate_delivery(): void
    {
        $notification = $this->createNotification(
            $this->createSubscription($this->profile()),
            30,
            'email',
            'processing'
        );

        $notification->update([
            'attempts' => 1,
            'last_attempt_at' => now()->subMinutes(30),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('failed', $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNull($notification->next_attempt_at);
        $this->assertNull($notification->sent_at);
        $this->assertStringContainsString(
            'delivery outcome is unknown',
            $notification->error_message
        );

        Carbon::setTestNow(now()->addHours(2));

        $this->assertSame(0, $this->sender()->sendPending());
        $this->assertSame(1, $notification->fresh()->attempts);
        Mail::assertNothingSent();
    }

    public function test_recovers_processing_at_final_attempt_and_ignores_recent_attempt(): void
    {
        $stale = $this->createNotification(
            $this->createSubscription($this->profile()),
            30,
            'email',
            'processing'
        );

        $stale->update([
            'attempts' => 3,
            'last_attempt_at' => now()->subHour(),
        ]);

        $recent = $this->createNotification(
            $this->createSubscription($this->profile()),
            30,
            'email',
            'processing'
        );

        $recent->update([
            'attempts' => 1,
            'last_attempt_at' => now()->subMinutes(29),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame('failed', $stale->fresh()->status);
        $this->assertSame(3, $stale->fresh()->attempts);
        $this->assertNull($stale->fresh()->next_attempt_at);

        $this->assertSame('processing', $recent->fresh()->status);
        $this->assertSame(1, $recent->fresh()->attempts);

        Mail::assertNothingSent();
    }

    public function test_recovers_legacy_processing_using_updated_at(): void
    {
        $notification = $this->createNotification(
            $this->createSubscription($this->profile()),
            30,
            'email',
            'processing'
        );

        $notification->forceFill([
            'last_attempt_at' => null,
            'updated_at' => now()->subHour(),
        ])->save();

        $this->assertSame(0, $this->sender()->sendPending());
        $this->assertSame('failed', $notification->fresh()->status);
        $this->assertNull($notification->fresh()->next_attempt_at);

        Mail::assertNothingSent();
    }

    public function test_recovery_leaves_admin_and_sent_notifications_unchanged(): void
    {
        $subscription = $this->createSubscription($this->profile());
        $admin = $this->createNotification($subscription, 30, 'admin', 'processing');
        $sent = $this->createNotification($subscription, 30, 'email', 'sent');

        $admin->update(['last_attempt_at' => now()->subHour()]);
        $sent->update([
            'attempts' => 1,
            'last_attempt_at' => now()->subHour(),
            'sent_at' => now()->subHour(),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());
        $this->assertSame('processing', $admin->fresh()->status);
        $this->assertSame('sent', $sent->fresh()->status);
        $this->assertNotNull($sent->fresh()->sent_at);

        Mail::assertNothingSent();
    }

    public function test_sends_pending_notifications_even_when_recovery_runs(): void
    {
        $stale = $this->createNotification(
            $this->createSubscription($this->profile()),
            30,
            'email',
            'processing'
        );
        $stale->update([
            'attempts' => 1,
            'last_attempt_at' => now()->subHour(),
        ]);

        $pending = $this->createNotification(
            $this->createSubscription($this->profile())
        );

        $this->assertSame(1, $this->sender()->sendPending());
        $this->assertSame('failed', $stale->fresh()->status);
        $this->assertSame('sent', $pending->fresh()->status);

        Mail::assertSent(SubscriptionExpirationMail::class, 1);
    }

    public function test_late_failure_cannot_reschedule_recovered_notification(): void
    {
        $notification = $this->createNotification(
            $this->createSubscription($this->profile())
        );

        Mail::shouldReceive('to')
            ->once()
            ->andReturnUsing(function () {
                Carbon::setTestNow(now()->addMinutes(31));

                // Симулира второ изпълнение на командата, докато
                // първоначалният процес е блокирал.
                $this->assertSame(0, $this->sender()->sendPending());

                throw new RuntimeException('Late SMTP failure');
            });

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('failed', $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNull($notification->next_attempt_at);
        $this->assertStringContainsString(
            'delivery outcome is unknown',
            $notification->error_message
        );
    }

    public function test_cancels_outdated_reminder(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile, 29);

        $notification = $this->createNotification(
            $subscription,
            30
        );

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame(
            'cancelled',
            $notification->fresh()->status
        );

        Mail::assertNothingSent();
    }

    public function test_records_failed_email_delivery(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);

        $notification = $this->createNotification($subscription);

        Mail::shouldReceive('to')
            ->once()
            ->with($profile->user->email)
            ->andThrow(new RuntimeException('SMTP connection failed'));

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('failed', $notification->status);
        $this->assertNull($notification->sent_at);

        $this->assertStringContainsString(
            'SMTP connection failed',
            $notification->error_message
        );
    }


    public function test_first_failure_schedules_retry_after_15_minutes(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException('SMTP unavailable'));

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('failed', $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNotNull($notification->last_attempt_at);

        $this->assertSame(
            now()->addMinutes(15)->toDateTimeString(),
            $notification->next_attempt_at->toDateTimeString()
        );
    }

    public function test_does_not_retry_before_scheduled_time(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        $notification->update([
            'status' => 'failed',
            'attempts' => 1,
            'last_attempt_at' => now(),
            'next_attempt_at' => now()->addMinutes(15),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());

        $this->assertSame(1, $notification->fresh()->attempts);

        Mail::assertNothingSent();
    }

    public function test_second_failure_schedules_retry_after_60_minutes(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        $notification->update([
            'status' => 'failed',
            'attempts' => 1,
            'last_attempt_at' => now()->subMinutes(15),
            'next_attempt_at' => now(),
        ]);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException('SMTP unavailable'));

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('failed', $notification->status);
        $this->assertSame(2, $notification->attempts);

        $this->assertSame(
            now()->addMinutes(60)->toDateTimeString(),
            $notification->next_attempt_at->toDateTimeString()
        );
    }

    public function test_stops_after_three_failed_attempts(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        $notification->update([
            'status' => 'failed',
            'attempts' => 2,
            'last_attempt_at' => now()->subHour(),
            'next_attempt_at' => now(),
        ]);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException('SMTP unavailable'));

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('failed', $notification->status);
        $this->assertSame(3, $notification->attempts);
        $this->assertNull($notification->next_attempt_at);

        Carbon::setTestNow(now()->addHours(2));

        $this->assertSame(0, $this->sender()->sendPending());
        $this->assertSame(3, $notification->fresh()->attempts);
    }

    public function test_successful_retry_clears_retry_schedule(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        $notification->update([
            'status' => 'failed',
            'attempts' => 1,
            'last_attempt_at' => now()->subMinutes(15),
            'next_attempt_at' => now(),
            'error_message' => 'SMTP unavailable',
        ]);

        $this->assertSame(1, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('sent', $notification->status);
        $this->assertSame(2, $notification->attempts);
        $this->assertNotNull($notification->sent_at);
        $this->assertNull($notification->next_attempt_at);
        $this->assertNull($notification->error_message);

        Mail::assertSent(SubscriptionExpirationMail::class, 1);

        $this->assertSame(0, $this->sender()->sendPending());

        Mail::assertSent(SubscriptionExpirationMail::class, 1);
    }

    public function test_cancels_retry_if_customer_has_renewed(): void
    {
        $profile = $this->profile();
        $subscription = $this->createSubscription($profile);
        $notification = $this->createNotification($subscription);

        $notification->update([
            'status' => 'failed',
            'attempts' => 1,
            'last_attempt_at' => now()->subMinutes(15),
            'next_attempt_at' => now(),
        ]);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'renewal_year',
            'status' => 'active',
            'starts_at' => $subscription->ends_at->copy(),
            'ends_at' => $subscription->ends_at->copy()->addYear(),
        ]);

        $this->assertSame(0, $this->sender()->sendPending());

        $notification->refresh();

        $this->assertSame('cancelled', $notification->status);
        $this->assertNull($notification->next_attempt_at);

        Mail::assertNothingSent();
    }
}
