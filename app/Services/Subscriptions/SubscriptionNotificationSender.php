<?php

namespace App\Services\Subscriptions;

use App\Mail\SubscriptionExpirationMail;
use App\Models\SubscriptionNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SubscriptionNotificationSender
{
    private const MAX_ATTEMPTS = 3;

    private const RETRY_DELAYS = [
        1 => 15,
        2 => 60,
    ];

    public function __construct(
        private CardSubscriptionService $subscriptionService
    ) {}

    /**
     * Известия, които могат да бъдат обработени.
     */
    private function eligibleNotifications(): Builder
    {
        return SubscriptionNotification::query()
            ->where('channel', 'email')
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where('scheduled_for', '<=', now())
            ->where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhere(function ($retry) {
                        $retry->where('status', 'failed')
                            ->whereNotNull('next_attempt_at')
                            ->where('next_attempt_at', '<=', now());
                    });
            });
    }

    /**
     * Обработва чакащите известия и планираните
     * повторни опити.
     */
    public function sendPending(): int
    {
        $sent = 0;

        $this->eligibleNotifications()
            ->chunkById(100, function ($notifications) use (&$sent) {
                foreach ($notifications as $notification) {
                    if ($this->send($notification)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /**
     * Изпраща конкретно известие.
     */
    public function send(SubscriptionNotification $notification): bool
    {
        $claimed = $this->eligibleNotifications()
            ->whereKey($notification->id)
            ->update([
                'status' => 'processing',
                'attempts' => DB::raw('attempts + 1'),
                'last_attempt_at' => now(),
                'next_attempt_at' => null,
                'error_message' => null,
            ]);

        if (! $claimed) {
            return false;
        }

        try {
            $notification->refresh();
            $notification->load('profile.user');

            $profile = $notification->profile;

            $subscription = $profile
                ? $this->subscriptionService
                ->getEffectiveExpiration($profile)
                : null;

            if (
                ! $subscription ||
                $subscription->id !== $notification->subscription_id
            ) {
                $this->cancel($notification);

                return false;
            }

            $today = now('Europe/Sofia')->startOfDay();

            $expiration = $subscription->ends_at
                ->copy()
                ->timezone('Europe/Sofia');

            $daysRemaining = (int) $today->diffInDays(
                $expiration->copy()->startOfDay(),
                false
            );

            if ($daysRemaining !== $notification->days_before) {
                $this->cancel($notification);

                return false;
            }

            $user = $profile->user;

            if (
                ! $user ||
                ! filter_var($user->email, FILTER_VALIDATE_EMAIL)
            ) {
                throw new RuntimeException(
                    'Customer email address is missing or invalid.'
                );
            }

            Mail::to($user->email)->send(
                new SubscriptionExpirationMail(
                    customerName: $profile->full_name
                        ?: $user->name
                        ?: 'Клиент',
                    daysRemaining: $daysRemaining,
                    expirationDate: $expiration->format('d.m.Y')
                        . ' г. в '
                        . $expiration->format('H:i')
                        . ' ч.'
                )
            );
        } catch (Throwable $exception) {
            $this->markFailed($notification, $exception);

            report($exception);

            return false;
        }

        // Записваме успешното изпращане извън catch блока.
        // При проблем с базата след SMTP изпращане
        // не планираме автоматично повторно изпращане.
        $notification->update([
            'status' => 'sent',
            'sent_at' => now(),
            'next_attempt_at' => null,
            'error_message' => null,
        ]);

        return true;
    }

    /**
     * Отменя неактуално известие.
     */
    private function cancel(
        SubscriptionNotification $notification
    ): void {
        $notification->update([
            'status' => 'cancelled',
            'next_attempt_at' => null,
            'error_message' => null,
        ]);
    }

    /**
     * Записва грешка и планира следващ опит.
     */
    private function markFailed(
        SubscriptionNotification $notification,
        Throwable $exception
    ): void {
        $attempts = $notification->attempts;

        $delay = self::RETRY_DELAYS[$attempts] ?? null;

        $nextAttemptAt = $attempts < self::MAX_ATTEMPTS
            && $delay !== null
            ? now()->addMinutes($delay)
            : null;

        $notification->update([
            'status' => 'failed',
            'next_attempt_at' => $nextAttemptAt,
            'error_message' => Str::limit(
                $exception->getMessage(),
                1000
            ),
        ]);
    }
}
