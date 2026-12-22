<?php

namespace App\Services\Subscriptions;

use App\Models\Profile;
use App\Models\SubscriptionNotification;

class SubscriptionNotificationService
{
    private const REMINDER_DAYS = [30, 7, 1];

    private const CHANNELS = ['email', 'admin'];

    public function __construct(
        private CardSubscriptionService $subscriptionService
    ) {}

    /**
     * Създава известия за изтичащи абонаменти.
     */
    public function generate(): int
    {
        $created = 0;
        $today = now('Europe/Sofia')->startOfDay();

        Profile::query()
            ->whereHas('subscriptions', function ($query) {
                $query->where('status', 'active')
                    ->where('starts_at', '<=', now())
                    ->where('ends_at', '>', now());
            })
            ->chunkById(100, function ($profiles) use (
                &$created,
                $today
            ) {
                foreach ($profiles as $profile) {
                    $subscription = $this->subscriptionService
                        ->getEffectiveExpiration($profile);

                    if (! $subscription) {
                        continue;
                    }

                    $expiration = $subscription->ends_at
                        ->copy()
                        ->timezone('Europe/Sofia')
                        ->startOfDay();

                    $daysRemaining = (int) $today
                        ->diffInDays($expiration, false);

                    if (! in_array(
                        $daysRemaining,
                        self::REMINDER_DAYS,
                        true
                    )) {
                        continue;
                    }

                    foreach (self::CHANNELS as $channel) {
                        $notification = SubscriptionNotification::firstOrCreate(
                            [
                                'subscription_id' => $subscription->id,
                                'days_before' => $daysRemaining,
                                'channel' => $channel,
                            ],
                            [
                                'profile_id' => $profile->id,
                                'status' => 'pending',
                                'scheduled_for' => now(),
                            ]
                        );

                        if ($notification->wasRecentlyCreated) {
                            $created++;
                        }
                    }
                }
            });

        return $created;
    }
}
