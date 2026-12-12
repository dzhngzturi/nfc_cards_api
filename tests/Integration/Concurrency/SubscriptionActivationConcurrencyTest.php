<?php

namespace Tests\Integration\Concurrency;

use App\Models\Card;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Integration\IntegrationTestCase;

class SubscriptionActivationConcurrencyTest extends IntegrationTestCase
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

        $command = [
            PHP_BINARY,
            base_path('tests/Integration/Support/SubscriptionWorker.php'),
            'activate',
            (string) $card->id,
        ];

        $first = new Process($command, base_path());
        $second = new Process($command, base_path());

        $first->setTimeout(30);
        $second->setTimeout(30);

        try {
            $this->assertSame(
                0,
                Subscription::query()
                    ->where('profile_id', $profile->id)
                    ->count()
            );

            DB::beginTransaction();

            try {
                DB::table('profiles')
                    ->where('id', $profile->id)
                    ->lockForUpdate()
                    ->first();

                $first->start();
                $second->start();

                $this->waitUntilReady($first);
                $this->waitUntilReady($second);

                $this->assertTrue($first->isRunning());
                $this->assertTrue($second->isRunning());
            } finally {
                DB::rollBack();
            }

            $first->wait();
            $second->wait();

            $this->assertTrue(
                $first->isSuccessful(),
                $first->getErrorOutput()
            );

            $this->assertTrue(
                $second->isSuccessful(),
                $second->getErrorOutput()
            );

            $firstResult = json_decode(
                $first->getOutput(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $secondResult = json_decode(
                $second->getOutput(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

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

    private function waitUntilReady(
        Process $process,
        float $timeout = 10.0
    ): void {
        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline) {
            $process->checkTimeout();

            $output = $process->getErrorOutput();

            if (preg_match('/^READY\r?$/m', $output) === 1) {
                return;
            }

            if (! $process->isRunning()) {
                $this->fail(
                    'Worker stopped before sending READY: '
                        . $process->getErrorOutput()
                );
            }

            usleep(10000);
        }

        $this->fail(
            'Worker did not send READY within the timeout: '
                . $process->getErrorOutput()
        );
    }
}
