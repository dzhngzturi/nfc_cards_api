<?php

namespace App\Services;

use App\Models\Card;
use App\Models\Profile;
use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Str;

class CardSubscriptionService
{
    public function activateIncludedSubscription(Card $card): void
    {
        if ($card->status !== 'active' || !$card->profile_id) {
            return;
        }

        // Заключваме профила, за да избегнем двойно активиране.
        $profile = Profile::query()
            ->whereKey($card->profile_id)
            ->lockForUpdate()
            ->firstOrFail();

        // Първата включена година се предоставя само веднъж.
        $alreadyGranted = Subscription::query()
            ->where('profile_id', $profile->id)
            ->where('plan', 'included_year')
            ->exists();

        if ($alreadyGranted) {
            return;
        }

        $startsAt = now();

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addYear(),
        ]);
    }

    /**
     * Няма гратисен период.
     */
    public function isActive(Profile $profile): bool
    {
        return $profile->subscriptions()
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->exists();
    }


    /**
     * Определя действителния край на активния абонамент,
     * включително последователните подновявания.
     */
    public function getEffectiveExpiration(Profile $profile): ?Subscription
    {
        return $this->activePeriods($profile, now())[1];
    }

    private function activePeriods(Profile $profile, Carbon $now): array
    {
        $subscriptions = $profile->relationLoaded('subscriptions')
            ? $profile->subscriptions
            : $profile->subscriptions()->get();

        $subscriptions = $subscriptions->where('status', 'active')->sortBy('starts_at');
        $current = $subscriptions->first(fn($period) =>
        $period->starts_at->lte($now) && $period->ends_at->gt($now));
        $effective = $current;

        if ($current) {
            foreach ($subscriptions as $period) {
                if (
                    $period->starts_at->lte($effective->ends_at)
                    && $period->ends_at->gt($effective->ends_at)
                ) {
                    $effective = $period;
                }
            }
        }

        return [$current, $effective];
    }

    public function getSummary(?Profile $profile): array
    {
        $now = now();
        $current = $effective = $expired = null;
        if ($profile) {
            [$current, $effective] = $this->activePeriods($profile, $now);
            if (!$current) {
                $periods = $profile->relationLoaded('subscriptions')
                    ? $profile->subscriptions : $profile->subscriptions()->get();
                $expired = $periods->filter(fn($period) => $period->ends_at->lte($now))
                    ->sortByDesc('ends_at')->first();
            }
        }
        return [
            'status' => $current ? 'active' : ($expired ? 'expired' : 'not_activated'),
            'plan' => ($current ?? $expired)?->plan,
            'starts_at' => ($current ?? $expired)?->starts_at,
            'ends_at' => ($effective ?? $expired)?->ends_at,
            'days_remaining' => $effective ? max(0, (int) ceil($now->diffInSeconds($effective->ends_at) / 86400)) : 0,
            'is_active' => $current !== null,
        ];
    }

    /**
     * Подновяване за 1 или 12 месеца.
     *
     * Един и същ ключ не може да създаде
     * втори абонамент.
     */
    public function renewalPeriod(Profile $profile, int $months): array
    {
        $now = now();

        $latestEnd = $profile->subscriptions()
            ->where('status', 'active')
            ->where('ends_at', '>', $now)
            ->max('ends_at');

        $startsAt = $latestEnd
            ? Carbon::parse($latestEnd)
            : $now;

        $endsAt = $startsAt->copy()
            ->addMonthsNoOverflow($months);

        return ['starts_at' => $startsAt, 'ends_at' => $endsAt];
    }

    public function renew(
        Profile $profile,
        int $months,
        string $idempotencyKey,
        ?string $paymentMethod = null,
        ?int $confirmedBy = null
    ): Subscription {
        if (! in_array($months, [1, 12], true)) {
            throw ValidationException::withMessages([
                'months' => ['Allowed values are 1 or 12.'],
            ]);
        }

        if (! Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['A valid UUID is required.'],
            ]);
        }

        if (! in_array($paymentMethod, ['cash', 'bank_transfer'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Изберете валиден начин на плащане.'],
            ]);
        }

        if (! $confirmedBy) {
            throw ValidationException::withMessages([
                'payment_confirmed' => ['Необходимо е потвърждение от администратор.'],
            ]);
        }

        return DB::transaction(function () use (
            $profile,
            $months,
            $idempotencyKey,
            $paymentMethod,
            $confirmedBy
        ) {
            $lockedProfile = Profile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();


            $existing = Subscription::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                $expectedPlan = $months === 12
                    ? 'renewal_year'
                    : 'renewal_month';

                if (
                    (int) $existing->profile_id !== (int) $lockedProfile->id
                    || $existing->plan !== $expectedPlan
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => [
                            'This key was already used for another renewal.',
                        ],
                    ]);
                }

                $existingPayment = $existing->payment;

                if (
                    ! $existingPayment
                    || $existingPayment->payment_method !== $paymentMethod
                    || (int) $existingPayment->confirmed_by !== $confirmedBy
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => [
                            'This renewal was already processed with different payment details.',
                        ],
                    ]);
                }

                return $existing;
            }


            ['starts_at' => $startsAt, 'ends_at' => $endsAt] = $this->renewalPeriod($lockedProfile, $months);

            $subscription = Subscription::create([
                'profile_id' => $lockedProfile->id,
                'plan' => $months === 12
                    ? 'renewal_year'
                    : 'renewal_month',
                'status' => 'active',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'idempotency_key' => $idempotencyKey,
            ]);

            SubscriptionPayment::create([
                'subscription_id' => $subscription->id,
                'confirmed_by' => $confirmedBy,
                'payment_method' => $paymentMethod,
                'confirmed_at' => now(),
            ]);

            return $subscription;
        });
    }
}
