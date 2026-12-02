<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\CardEvent;
use App\Models\ContactLead;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCardSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function makeCard(): Card
    {
        $user = User::factory()->create();
        $profile = $user->profile()->firstOrFail();

        $profile->update(['is_public' => true]);

        return Card::create([
            'user_id' => $user->id,
            'profile_id' => $profile->id,
            'uid' => 'subscription-test-' . uniqid(),
            'label' => 'Subscription Test Card',
            'status' => 'active',
        ]);
    }

    private function addSubscription(
        Card $card,
        string $startsAt,
        string $endsAt
    ): Subscription {
        return Subscription::create([
            'profile_id' => $card->profile_id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }

    private function scanUrl(Card $card): string
    {
        return "/api/public/cards/{$card->uid}";
    }

    public function test_active_subscription_allows_public_scan(): void
    {
        $card = $this->makeCard();

        $this->addSubscription(
            $card,
            now()->subDay()->toDateTimeString(),
            now()->addYear()->toDateTimeString()
        );

        $this->getJson($this->scanUrl($card))
            ->assertOk()
            ->assertJsonPath('card.uid', $card->uid);
    }

    public function test_expired_subscription_blocks_public_scan(): void
    {
        $card = $this->makeCard();

        $this->addSubscription(
            $card,
            now()->subYear()->toDateTimeString(),
            now()->subSecond()->toDateTimeString()
        );

        $this->getJson($this->scanUrl($card))
            ->assertForbidden()
            ->assertJsonPath('code', 'SUBSCRIPTION_REQUIRED');

        $this->assertNull($card->fresh()->last_scanned_at);
    }

    public function test_missing_subscription_blocks_public_scan(): void
    {
        $card = $this->makeCard();

        $this->getJson($this->scanUrl($card))
            ->assertForbidden()
            ->assertJsonPath('code', 'SUBSCRIPTION_REQUIRED');
    }

    public function test_renewal_restores_public_access(): void
    {
        $card = $this->makeCard();

        $this->addSubscription(
            $card,
            now()->subYear()->toDateTimeString(),
            now()->subDay()->toDateTimeString()
        );

        $this->getJson($this->scanUrl($card))
            ->assertForbidden();

        $this->addSubscription(
            $card,
            now()->subMinute()->toDateTimeString(),
            now()->addYear()->toDateTimeString()
        );

        $this->getJson($this->scanUrl($card))
            ->assertOk();

        $this->assertDatabaseCount('cards', 1);
        $this->assertDatabaseCount('subscriptions', 2);
    }

    public function test_expired_subscription_blocks_new_leads(): void
    {
        $card = $this->makeCard();

        $this->addSubscription(
            $card,
            now()->subYear()->toDateTimeString(),
            now()->subDay()->toDateTimeString()
        );

        $this->postJson($this->scanUrl($card) . '/lead', [
            'name' => 'Test Contact',
            'phone' => '0888000000',
        ])->assertForbidden();

        $this->assertSame(
            0,
            ContactLead::where('card_id', $card->id)->count()
        );
    }

    public function test_expired_subscription_blocks_new_events(): void
    {
        $card = $this->makeCard();

        $this->addSubscription(
            $card,
            now()->subYear()->toDateTimeString(),
            now()->subDay()->toDateTimeString()
        );

        $this->postJson($this->scanUrl($card) . '/events', [
            'event' => 'view',
        ])->assertForbidden();

        $this->assertSame(
            0,
            CardEvent::where('card_id', $card->id)->count()
        );
    }

    public function test_expiration_preserves_profile_and_card(): void
    {
        $card = $this->makeCard();
        $profileId = $card->profile_id;

        $this->addSubscription(
            $card,
            now()->subYear()->toDateTimeString(),
            now()->subDay()->toDateTimeString()
        );

        $this->getJson($this->scanUrl($card))
            ->assertForbidden();

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'profile_id' => $profileId,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('profiles', [
            'id' => $profileId,
        ]);
    }
}
