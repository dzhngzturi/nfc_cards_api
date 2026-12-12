<?php

namespace Tests\Integration\Concurrency;

use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Integration\ConcurrencyTestCase;

class SubscriptionRenewalConcurrencyTest extends ConcurrencyTestCase
{
    public function test_concurrent_renewals_with_same_key_do_not_duplicate_payment(): void
    {
        $user = User::factory()->create();

        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $profile = $user->profile()->firstOrFail();

        $key = (string) Str::uuid();

        $arguments = [
            'renew',
            (string) $profile->id,
            '12',
            $key,
            'cash',
            (string) $admin->id,
        ];

        $first = $this->createWorker($arguments);
        $second = $this->createWorker($arguments);

        try {
            $this->runConcurrentWorkers(
                $profile->id,
                $first,
                $second
            );

            $firstResult = $this->workerResult($first);
            $secondResult = $this->workerResult($second);

            $this->assertTrue($firstResult['success']);
            $this->assertTrue($secondResult['success']);

            $this->assertSame(
                $firstResult['subscription_id'],
                $secondResult['subscription_id']
            );

            $subscriptions = Subscription::query()
                ->where('profile_id', $profile->id)
                ->get();

            $this->assertCount(1, $subscriptions);

            $subscription = $subscriptions->first();

            $this->assertSame(
                $key,
                $subscription->idempotency_key
            );

            $this->assertSame(
                'renewal_year',
                $subscription->plan
            );

            $this->assertSame(
                1,
                SubscriptionPayment::query()
                    ->where('subscription_id', $subscription->id)
                    ->count()
            );

            $this->assertDatabaseHas('subscription_payments', [
                'subscription_id' => $subscription->id,
                'confirmed_by' => $admin->id,
                'payment_method' => 'cash',
            ]);
        } finally {
            $first->stop();
            $second->stop();

            $subscriptionIds = Subscription::query()
                ->where('profile_id', $profile->id)
                ->pluck('id');

            SubscriptionPayment::query()
                ->whereIn('subscription_id', $subscriptionIds)
                ->delete();

            Subscription::query()
                ->where('profile_id', $profile->id)
                ->delete();

            $user->profile()->delete();
            $admin->profile()->delete();

            $user->delete();
            $admin->delete();
        }
    }
}
