<?php

namespace Tests\Integration\Concurrency;

use App\Models\Card;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Integration\ConcurrencyTestCase;

class SubscriptionActivationConcurrencyTest extends ConcurrencyTestCase
{
    public function test_concurrent_activation_creates_only_one_included_year(): void
    {
        $owner = User::factory()->create();

        $profile = $owner->profile()->firstOrFail();

        $card = Card::create([
            'user_id' => $owner->id,
            'profile_id' => $profile->id,
            'uid' => 'concurrent-' . Str::uuid(),
            'label' => 'Concurrency test NFC card',
            'status' => 'active',
        ]);

        $first = $this->createWorker(['activate', (string) $card->id]);
        $second = $this->createWorker(['activate', (string) $card->id]);

        try {
            $this->assertSame(
                0,
                Subscription::query()
                    ->where('profile_id', $profile->id)
                    ->count()
            );

            $this->runConcurrentWorkers($profile->id, $first, $second);
            $firstResult = $this->workerResult($first);
            $secondResult = $this->workerResult($second);

            $this->assertTrue($firstResult['success']);
            $this->assertTrue($secondResult['success']);

            $this->assertSame(
                $card->id,
                $firstResult['card_id']
            );

            $this->assertSame(
                $card->id,
                $secondResult['card_id']
            );

            $subscriptions = Subscription::query()
                ->where('profile_id', $profile->id)
                ->get();

            $this->assertCount(1, $subscriptions);

            $subscription = $subscriptions->first();

            $this->assertSame(
                'included_year',
                $subscription->plan
            );

            $this->assertSame(
                'active',
                $subscription->status
            );

            $this->assertEquals(
                $subscription->starts_at->copy()->addYear(),
                $subscription->ends_at
            );

            $this->assertSame(
                0,
                SubscriptionPayment::query()
                    ->where('subscription_id', $subscription->id)
                    ->count()
            );

            $this->assertSame(
                'active',
                $card->fresh()->status
            );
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

            $card->delete();

            $profile->delete();

            $owner->delete();
        }
    }

}
