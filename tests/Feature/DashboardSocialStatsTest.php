<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\CardEvent;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardSocialStatsTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true]);
    }

    private function card(User $owner): Card
    {
        return Card::create([
            'user_id' => $owner->id,
            'profile_id' => $owner->profile()->firstOrFail()->id,
            'uid' => 'dashboard-' . Str::uuid(),
            'label' => 'Dashboard test card',
            'status' => 'active',
        ]);
    }

    private function record(Card $card, string $event, ?int $profileId = null, ?Carbon $at = null): void
    {
        $row = new CardEvent([
            'card_id' => $card->id,
            'profile_id' => $profileId ?? $card->profile_id,
            'event' => $event,
        ]);

        if ($at !== null) {
            $row->forceFill(['created_at' => $at, 'updated_at' => $at]);
        }

        $row->save();
    }

    private function assertSocialClicks(Card $card, int $count, int $days = 30): void
    {
        $overview = $this->getJson('/api/dashboard/overview?days=' . $days)
            ->assertOk();

        $cards = collect($overview->json('cards'))->keyBy('uid');
        $this->assertSame($count, $cards->get($card->uid)['stats']['social_clicks']);

        $this->getJson("/api/dashboard/cards/{$card->uid}/stats?days={$days}")
            ->assertOk()
            ->assertJsonPath('totals.social_clicks', $count);
    }

    public function test_all_supported_social_platforms_are_counted_in_both_customer_endpoints(): void
    {
        $owner = $this->customer();
        $card = $this->card($owner);

        Subscription::create([
            'profile_id' => $card->profile_id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);

        $platforms = [
            'facebook',
            'instagram',
            'linkedin',
            'tiktok',
            'twitter',
            'x',
            'youtube',
            'whatsapp',
            'viber',
            'telegram',
            'signal',
            'messenger',
            'revolut',
            'paypal',
            'github',
            'behance',
            'dribbble',
            'pinterest',
            'snapchat',
            'threads',
            'discord',
            'skype',
            'zoom',
            'calendly',
            'tripadvisor',
            'booking',
            'airbnb',
            'google_maps',
            'waze',
            'website',
        ];

        // Record events via the real public endpoint to test the full flow.
        foreach ($platforms as $platform) {
            $this->postJson("/api/public/cards/{$card->uid}/events", [
                'event' => 'click_social_' . $platform,
                'session_id' => 'first-session',
            ])->assertCreated();
        }

        // Legacy requests are normalized before storage, and count as additional clicks.
        $this->postJson("/api/public/cards/{$card->uid}/events", [
            'event' => 'click_social',
            'social_key' => 'whatsapp',
            'session_id' => 'second-session',
        ])->assertCreated();

        // Repeated clicks in the same session are de-duplicated by the existing API.
        $this->postJson("/api/public/cards/{$card->uid}/events", [
            'event' => 'click_social_whatsapp',
            'session_id' => 'second-session',
        ])
            ->assertOk()
            ->assertJsonPath('skipped', true);

        foreach (['view', 'click_call', 'click_email', 'click_website', 'click_share'] as $event) {
            $this->postJson("/api/public/cards/{$card->uid}/events", [
                'event' => $event,
                'session_id' => 'first-session',
            ])->assertCreated();
        }

        $this->assertDatabaseCount('card_events', 36);

        Sanctum::actingAs($owner);

        $this->assertSocialClicks($card, 31);

        $this->getJson("/api/dashboard/cards/{$card->uid}/stats")
            ->assertOk()
            ->assertJsonPath('totals.views', 1)
            ->assertJsonPath('totals.click_call', 1)
            ->assertJsonPath('totals.click_share', 1)
            ->assertJsonPath('totals.unique_sessions', 2);
    }

    public function test_social_counts_respect_card_and_profile_ownership(): void
    {
        $owner = $this->customer();
        $previousOwner = $this->customer();
        $card = $this->card($owner);
        $secondCard = $this->card($owner);
        $foreignCard = $this->card($previousOwner);

        $this->record($card, 'click_social_telegram');
        $this->record($card, 'click_social_whatsapp');

        // A prior owner's event is retained after card transfer, but must never
        // enter the current owner's statistics.
        $this->record($card, 'click_social_viber', $previousOwner->profile()->firstOrFail()->id);

        $this->record($secondCard, 'click_social_youtube');
        $this->record($foreignCard, 'click_social_instagram');

        Sanctum::actingAs($owner);

        $this->assertSocialClicks($card, 2);
        $this->assertSocialClicks($secondCard, 1);

        $this->getJson('/api/dashboard/overview')
            ->assertOk()
            ->assertJsonCount(2, 'cards');

        $this->getJson("/api/dashboard/cards/{$foreignCard->uid}/stats")
            ->assertNotFound();
    }

    public function test_social_counts_respect_selected_calendar_period(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 12:00:00'));

        $owner = $this->customer();
        $card = $this->card($owner);

        $this->record($card, 'click_social_telegram', at: now()->startOfDay());
        $this->record($card, 'click_social_whatsapp', at: now()->subDays(6)->startOfDay());
        $this->record($card, 'click_social_viber', at: now()->subDays(7)->endOfDay());
        $this->record($card, 'click_social_youtube', at: now()->subDays(30));

        Sanctum::actingAs($owner);

        $this->assertSocialClicks($card, 1, 0);
        $this->assertSocialClicks($card, 2, 7);
        $this->assertSocialClicks($card, 3, 30);
    }

    public function test_non_social_events_are_not_counted_and_empty_cards_return_zero(): void
    {
        $owner = $this->customer();
        $card = $this->card($owner);
        $emptyCard = $this->card($owner);

        foreach (['view', 'click_call', 'click_email', 'click_website', 'click_share'] as $event) {
            $this->record($card, $event);
        }

        Sanctum::actingAs($owner);

        $this->assertSocialClicks($card, 0);
        $this->assertSocialClicks($emptyCard, 0);
    }

    public function test_dashboard_cards_compatibility_endpoint_matches_overview(): void
    {
        $owner = $this->customer();
        $card = $this->card($owner);
        $this->card($this->customer());
        $this->record($card, 'click_social_whatsapp');

        Sanctum::actingAs($owner);

        $expected = $this->getJson('/api/dashboard/overview?days=7')
            ->assertOk()
            ->assertJsonCount(1, 'cards')
            ->json();

        $this->getJson('/api/dashboard/cards?days=7')
            ->assertOk()
            ->assertExactJson($expected);
    }

    public function test_guest_cannot_access_dashboard_cards_compatibility_endpoint(): void
    {
        $this->getJson('/api/dashboard/cards')
            ->assertUnauthorized();
    }
}
