<?php

namespace App\Services\Subscriptions;

use App\Models\Card;
use App\Models\Profile;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CardSubscriptionService
{
    private const ALLOWED_MONTHS = [1, 12];

    private const PAYMENT_METHODS = [
        'cash',
        'bank_transfer',
    ];

    public function activateIncludedSubscription(Card $card): void
    {
        if ($card->status !== 'active' || !$card->profile_id) {
            return;
        }

        DB::transaction(function () use ($card): void {
            $profile = $this->lockProfile($card->profile_id);

            // Първата включена година се предоставя само веднъж.
            $alreadyGranted = Subscription::query()
                ->where('profile_id', $profile->id)
                ->where('plan', 'included_year')
                ->lockForUpdate()
                ->first(['id']);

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
        });
    }

    /**
     * Няма гратисен период.
     */
    public function isActive(Profile $profile): bool
    {
        $now = now();

        return $profile->subscriptions()
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->exists();
    }

    /**
     * Определя действителния край на активния абонамент,
     * включително последователните подновявания.
     */
    public function getEffectiveExpiration(
        Profile $profile
    ): ?Subscription {
        $periods = $this->getPeriods($profile);

        return $this->activePeriods($periods, now())[1];
    }

    public function getSummary(?Profile $profile): array
    {
        $now = now();

        $current = null;
        $effective = null;
        $expired = null;

        if ($profile) {
            $periods = $this->getPeriods($profile);

            [$current, $effective] = $this->activePeriods(
                $periods,
                $now
            );

            if (!$current) {
                $expired = $periods
                    ->filter(
                        fn($period) => $period->ends_at->lte($now)
                    )
                    ->sortByDesc('ends_at')
                    ->first();
            }
        }

        return [
            'status' => $current
                ? 'active'
                : ($expired ? 'expired' : 'not_activated'),

            'plan' => ($current ?? $expired)?->plan,

            'starts_at' => ($current ?? $expired)?->starts_at,

            'ends_at' => ($effective ?? $expired)?->ends_at,

            'days_remaining' => $effective
                ? max(
                    0,
                    (int) ceil(
                        $now->diffInSeconds($effective->ends_at) / 86400
                    )
                )
                : 0,

            'is_active' => $current !== null,
        ];
    }

    /**
     * Изчислява периода за подновяване.
     */
    public function renewalPeriod(
        Profile $profile,
        int $months
    ): array {
        $this->validateMonths($months);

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

        return [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ];
    }

    /**
     * Подновяване за 1 или 12 месеца.
     *
     * Един и същ ключ не може да създаде
     * втори абонамент.
     */
    public function renew(
        Profile $profile,
        int $months,
        string $idempotencyKey,
        ?string $paymentMethod = null,
        ?int $confirmedBy = null
    ): Subscription {
        $this->validateMonths($months);

        if (!Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => [
                    'A valid UUID is required.',
                ],
            ]);
        }

        if (!in_array(
            $paymentMethod,
            self::PAYMENT_METHODS,
            true
        )) {
            throw ValidationException::withMessages([
                'payment_method' => [
                    'Изберете валиден начин на плащане.',
                ],
            ]);
        }

        if (!$confirmedBy) {
            throw ValidationException::withMessages([
                'payment_confirmed' => [
                    'Необходимо е потвърждение от администратор.',
                ],
            ]);
        }

        $plan = $this->renewalPlan($months);

        try {
            return DB::transaction(function () use (
                $profile,
                $months,
                $plan,
                $idempotencyKey,
                $paymentMethod,
                $confirmedBy
            ): Subscription {
                $lockedProfile = $this->lockProfile($profile->id);

                $existing = Subscription::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return $this->validateExistingRenewal(
                        $existing,
                        $lockedProfile,
                        $plan,
                        $paymentMethod,
                        $confirmedBy
                    );
                }

                [
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                ] = $this->renewalPeriod(
                    $lockedProfile,
                    $months
                );

                $subscription = Subscription::create([
                    'profile_id' => $lockedProfile->id,
                    'plan' => $plan,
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
        } catch (UniqueConstraintViolationException $exception) {
            // Възможно е друга заявка вече да е използвала ключа.
            $existing = Subscription::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if (!$existing) {
                throw $exception;
            }

            return $this->validateExistingRenewal(
                $existing,
                $profile,
                $plan,
                $paymentMethod,
                $confirmedBy
            );
        }
    }

    private function lockProfile(int $profileId): Profile
    {
        return Profile::query()
            ->whereKey($profileId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function getPeriods(Profile $profile): Collection
    {
        return $profile->relationLoaded('subscriptions')
            ? $profile->subscriptions
            : $profile->subscriptions()->get();
    }

    private function activePeriods(
        Collection $subscriptions,
        Carbon $now
    ): array {
        $subscriptions = $subscriptions
            ->where('status', 'active')
            ->sortBy('starts_at');

        $current = $subscriptions->first(
            fn($period) =>
            $period->starts_at->lte($now)
                && $period->ends_at->gt($now)
        );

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

    private function validateMonths(int $months): void
    {
        if (!in_array($months, self::ALLOWED_MONTHS, true)) {
            throw ValidationException::withMessages([
                'months' => [
                    'Allowed values are 1 or 12.',
                ],
            ]);
        }
    }

    private function renewalPlan(int $months): string
    {
        return $months === 12
            ? 'renewal_year'
            : 'renewal_month';
    }

    private function validateExistingRenewal(
        Subscription $existing,
        Profile $profile,
        string $plan,
        string $paymentMethod,
        int $confirmedBy
    ): Subscription {
        if (
            (int) $existing->profile_id !== (int) $profile->id
            || $existing->plan !== $plan
        ) {
            throw ValidationException::withMessages([
                'idempotency_key' => [
                    'This key was already used for another renewal.',
                ],
            ]);
        }

        $existingPayment = $existing->payment;

        if (
            !$existingPayment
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
}
