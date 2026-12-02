<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\CardEvent;
use App\Models\User;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCardEventTest extends TestCase
{
    use RefreshDatabase;


    private function makeCard(string $status = 'active', bool $isPublic = true): Card
    {
        $user = User::factory()->create();

        $profile = $user->profile()->firstOrFail();

        $profile->update([
            'is_public' => $isPublic,
        ]);

        $card = Card::create([
            'user_id' => $user->id,
            'profile_id' => $profile->id,
            'uid' => 'test-event-' . uniqid(),
            'label' => 'Test NFC Card',
            'status' => $status,
        ]);

        if ($status === 'active') {
            Subscription::create([
                'profile_id' => $profile->id,
                'plan' => 'included_year',
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
            ]);
        }

        return $card;
    }


    private function endpoint(Card $card): string
    {
        return '/api/public/cards/' . $card->uid . '/events';
    }

    public function test_view_event_is_recorded(): void
    {
        $card = $this->makeCard();

        $this->postJson($this->endpoint($card), [
            'event' => 'view',
            'session_id' => 'session-1',
        ])->assertCreated()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'event' => 'view',
            'session_id' => 'session-1',
        ]);
    }

    public function test_telegram_and_whatsapp_events_are_recorded(): void
    {
        $card = $this->makeCard();

        foreach (['telegram', 'whatsapp'] as $key) {
            $this->postJson($this->endpoint($card), [
                'event' => 'click_social_' . $key,
                'session_id' => 'session-' . $key,
            ])->assertCreated();

            $this->assertDatabaseHas('card_events', [
                'card_id' => $card->id,
                'event' => 'click_social_' . $key,
                'social_key' => $key,
            ]);
        }
    }

    public function test_legacy_social_event_is_normalized(): void
    {
        $card = $this->makeCard();

        $this->postJson($this->endpoint($card), [
            'event' => 'click_social',
            'social_key' => 'linkedin',
        ])->assertCreated();

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'event' => 'click_social_linkedin',
            'social_key' => 'linkedin',
        ]);
    }

    public function test_unknown_social_event_is_rejected(): void
    {
        $card = $this->makeCard();

        $this->postJson($this->endpoint($card), [
            'event' => 'click_social_unknownplatform',
        ])->assertUnprocessable();

        $this->assertSame(0, CardEvent::where('card_id', $card->id)->count());
    }

    public function test_mismatched_social_key_is_rejected(): void
    {
        $card = $this->makeCard();

        $this->postJson($this->endpoint($card), [
            'event' => 'click_social_telegram',
            'social_key' => 'whatsapp',
        ])->assertUnprocessable();

        $this->assertSame(0, CardEvent::where('card_id', $card->id)->count());
    }

    public function test_repeated_view_in_same_session_is_deduplicated(): void
    {
        $card = $this->makeCard();
        $payload = ['event' => 'view', 'session_id' => 'same-session'];

        $this->postJson($this->endpoint($card), $payload)->assertCreated();
        $this->postJson($this->endpoint($card), $payload)
            ->assertOk()
            ->assertJsonPath('skipped', true);

        $this->assertSame(1, CardEvent::where('card_id', $card->id)->count());
    }

    public function test_inactive_card_cannot_record_events(): void
    {
        $card = $this->makeCard('inactive');

        $this->postJson($this->endpoint($card), ['event' => 'view'])
            ->assertNotFound();

        $this->assertSame(0, CardEvent::where('card_id', $card->id)->count());
    }

    public function test_nonpublic_profile_cannot_record_events(): void
    {
        $card = $this->makeCard('active', false);

        $this->postJson($this->endpoint($card), ['event' => 'view'])
            ->assertNotFound();

        $this->assertSame(0, CardEvent::where('card_id', $card->id)->count());
    }

    public function test_invalid_event_is_rejected(): void
    {
        $card = $this->makeCard();

        $this->postJson($this->endpoint($card), ['event' => 'made_up_event'])
            ->assertUnprocessable();
    }
}
