<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\CardEvent;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CardAnalyticsIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(): User
    {
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $profile = $user->profile()->firstOrFail();

        $profile->update([
            'is_public' => true,
        ]);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);

        return $user->load('profile');
    }

    private function makeCard(User $user): Card
    {
        return Card::create([
            'user_id' => $user->id,
            'profile_id' => $user->profile->id,
            'uid' => 'analytics-' . uniqid(),
            'label' => 'Analytics Isolation Card',
            'status' => 'active',
        ]);
    }

    private function transferCard(
        Card $card,
        User $newOwner
    ): Card {
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->putJson(
            "/api/admin/cards/{$card->id}",
            [
                'user_id' => $newOwner->id,
                'profile_id' => $newOwner->profile->id,
            ]
        )->assertOk();

        return $card->refresh();
    }

    private function recordView(
        Card $card,
        string $sessionId
    ): void {
        $this->postJson(
            "/api/public/cards/{$card->uid}/events",
            [
                'event' => 'view',
                'session_id' => $sessionId,
            ]
        )->assertCreated();
    }

    private function recordLead(
        Card $card,
        string $name
    ): void {
        Mail::fake();

        $this->postJson(
            "/api/public/cards/{$card->uid}/lead",
            [
                'name' => $name,
                'phone' => '0888000000',
            ]
        )->assertCreated();
    }

    private function statsUrl(Card $card): string
    {
        return "/api/dashboard/cards/{$card->uid}/stats?days=30";
    }

    public function test_events_are_assigned_to_current_profile(): void
    {
        $owner = $this->makeCustomer();
        $card = $this->makeCard($owner);

        $this->recordView($card, 'owner-session');

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'profile_id' => $owner->profile->id,
            'event' => 'view',
            'session_id' => 'owner-session',
        ]);
    }

    public function test_new_owner_cannot_see_previous_owner_analytics(): void
    {
        $oldOwner = $this->makeCustomer();
        $newOwner = $this->makeCustomer();

        $card = $this->makeCard($oldOwner);

        $this->recordView($card, 'old-session');

        $this->postJson(
            "/api/public/cards/{$card->uid}/events",
            [
                'event' => 'click_call',
                'session_id' => 'old-session',
            ]
        )->assertCreated();

        $this->postJson(
            "/api/public/cards/{$card->uid}/events",
            [
                'event' => 'click_social_facebook',
                'session_id' => 'old-session',
            ]
        )->assertCreated();

        Sanctum::actingAs($oldOwner);

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.views', 1)
            ->assertJsonPath('totals.click_call', 1)
            ->assertJsonPath('totals.social_clicks', 1);

        $card = $this->transferCard($card, $newOwner);

        Sanctum::actingAs($newOwner);

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.views', 0)
            ->assertJsonPath('totals.unique_sessions', 0)
            ->assertJsonPath('totals.click_call', 0)
            ->assertJsonPath('totals.social_clicks', 0)
            ->assertJsonCount(0, 'series.views_by_day');

        $this->getJson('/api/dashboard/overview?days=30')
            ->assertOk()
            ->assertJsonPath('cards.0.uid', $card->uid)
            ->assertJsonPath('cards.0.stats.views', 0)
            ->assertJsonPath('cards.0.stats.unique_sessions', 0)
            ->assertJsonPath('cards.0.stats.calls', 0)
            ->assertJsonPath('cards.0.stats.social_clicks', 0);

        $this->recordView($card, 'new-session');

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.views', 1)
            ->assertJsonPath('totals.unique_sessions', 1)
            ->assertJsonCount(1, 'series.views_by_day');

        $this->getJson('/api/dashboard/overview?days=30')
            ->assertOk()
            ->assertJsonPath('cards.0.stats.views', 1)
            ->assertJsonPath('cards.0.stats.unique_sessions', 1);

        Sanctum::actingAs($oldOwner);

        $this->getJson($this->statsUrl($card))
            ->assertNotFound();

        $this->getJson('/api/dashboard/overview?days=30')
            ->assertOk()
            ->assertJsonCount(0, 'cards');

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'profile_id' => $oldOwner->profile->id,
            'session_id' => 'old-session',
        ]);

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'profile_id' => $newOwner->profile->id,
            'session_id' => 'new-session',
        ]);
    }

    public function test_new_owner_cannot_see_previous_owner_lead_counts(): void
    {
        $oldOwner = $this->makeCustomer();
        $newOwner = $this->makeCustomer();

        $card = $this->makeCard($oldOwner);

        $this->recordLead($card, 'Old Owner Contact');

        Sanctum::actingAs($oldOwner);

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.leads', 1);

        $card = $this->transferCard($card, $newOwner);

        Sanctum::actingAs($newOwner);

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.leads', 0);

        $this->getJson('/api/dashboard/overview?days=30')
            ->assertOk()
            ->assertJsonPath('cards.0.stats.leads', 0);

        $this->recordLead($card, 'New Owner Contact');

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.leads', 1);

        $this->getJson('/api/dashboard/overview?days=30')
            ->assertOk()
            ->assertJsonPath('cards.0.stats.leads', 1);

        $this->assertDatabaseHas('contact_leads', [
            'card_id' => $card->id,
            'profile_id' => $oldOwner->profile->id,
        ]);

        $this->assertDatabaseHas('contact_leads', [
            'card_id' => $card->id,
            'profile_id' => $newOwner->profile->id,
        ]);

        $this->assertDatabaseCount('contact_leads', 2);
    }

    public function test_admin_analytics_preserves_complete_card_history(): void
    {
        $oldOwner = $this->makeCustomer();
        $newOwner = $this->makeCustomer();

        $card = $this->makeCard($oldOwner);

        $this->recordView($card, 'old-session');
        $this->recordLead($card, 'Old Contact');

        $card = $this->transferCard($card, $newOwner);

        $this->recordView($card, 'new-session');
        $this->recordLead($card, 'New Contact');

        CardEvent::create([
            'card_id' => $card->id,
            'profile_id' => null,
            'event' => 'view',
            'session_id' => 'legacy-session',
        ]);

        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/analytics/overview?days=30')
            ->assertOk()
            ->assertJsonPath('totals.views', 3)
            ->assertJsonPath('totals.unique_sessions', 3)
            ->assertJsonPath('totals.leads', 2);

        $this->getJson('/api/admin/analytics/cards?days=30')
            ->assertOk()
            ->assertJsonPath('cards.0.uid', $card->uid)
            ->assertJsonPath('cards.0.stats.views', 3)
            ->assertJsonPath('cards.0.stats.leads', 2);

        $this->getJson(
            "/api/admin/analytics/cards/{$card->uid}/stats?days=30"
        )
            ->assertOk()
            ->assertJsonPath('totals.views', 3)
            ->assertJsonPath('totals.unique_sessions', 3)
            ->assertJsonPath('totals.leads', 2);

        $this->assertDatabaseCount('card_events', 3);
    }

    public function test_last_scanned_at_is_reset_on_card_transfer(): void
    {
        $oldOwner = $this->makeCustomer();
        $newOwner = $this->makeCustomer();

        $card = $this->makeCard($oldOwner);

        $card->last_scanned_at = now()->subHour();
        $card->save();

        $originalScan = $card->fresh()
            ->getRawOriginal('last_scanned_at');

        $this->assertNotNull($originalScan);

        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->putJson(
            "/api/admin/cards/{$card->id}",
            ['label' => 'Updated Label']
        )->assertOk();

        $this->assertSame(
            $originalScan,
            $card->fresh()->getRawOriginal('last_scanned_at')
        );

        $originalUid = $card->uid;

        $card = $this->transferCard($card, $newOwner);

        $this->assertNull($card->last_scanned_at);

        $this->assertSame($originalUid, $card->uid);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'uid' => $originalUid,
            'user_id' => $newOwner->id,
            'profile_id' => $newOwner->profile->id,
            'last_scanned_at' => null,
        ]);
    }

    public function test_legacy_events_without_profile_are_excluded_from_customer_analytics(): void
    {
        $owner = $this->makeCustomer();
        $card = $this->makeCard($owner);

        CardEvent::create([
            'card_id' => $card->id,
            'profile_id' => null,
            'event' => 'view',
            'session_id' => 'legacy-session',
        ]);

        $this->recordView($card, 'current-session');

        Sanctum::actingAs($owner);

        $this->getJson($this->statsUrl($card))
            ->assertOk()
            ->assertJsonPath('totals.views', 1)
            ->assertJsonPath('totals.unique_sessions', 1);

        $this->getJson('/api/dashboard/overview?days=30')
            ->assertOk()
            ->assertJsonPath('cards.0.stats.views', 1)
            ->assertJsonPath('cards.0.stats.unique_sessions', 1);

        $this->assertDatabaseCount('card_events', 2);
    }

    public function test_event_deduplication_is_isolated_by_profile(): void
    {
        $oldOwner = $this->makeCustomer();
        $newOwner = $this->makeCustomer();

        $card = $this->makeCard($oldOwner);

        $sessionId = 'shared-session';

        $this->recordView($card, $sessionId);

        $card = $this->transferCard($card, $newOwner);

        $this->recordView($card, $sessionId);

        $this->postJson(
            "/api/public/cards/{$card->uid}/events",
            [
                'event' => 'view',
                'session_id' => $sessionId,
            ]
        )
            ->assertOk()
            ->assertJsonPath('skipped', true);

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'profile_id' => $oldOwner->profile->id,
            'session_id' => $sessionId,
        ]);

        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'profile_id' => $newOwner->profile->id,
            'session_id' => $sessionId,
        ]);

        $this->assertDatabaseCount('card_events', 2);
    }
}
