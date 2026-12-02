<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Models\Card;
use App\Models\CardEvent;
use App\Models\ContactLead;

class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_analytics(): void
    {
        $this->getJson('/api/admin/analytics/overview')
            ->assertUnauthorized();

        $this->getJson('/api/admin/analytics/cards')
            ->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_analytics(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/admin/analytics/overview')
            ->assertForbidden();
    }

    public function test_admin_can_load_overview(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/analytics/overview?days=30')
            ->assertOk()
            ->assertJsonStructure([
                'ok',
                'days',
                'totals',
                'social',
                'series',
            ]);
    }

    public function test_admin_can_load_cards_list(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/analytics/cards?days=30')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('days', 30)
            ->assertJsonStructure([
                'ok',
                'days',
                'sort',
                'dir',
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                ],
                'cards',
            ]);
    }

    public function test_admin_can_search_cards(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/analytics/cards?q=test')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure([
                'pagination',
                'cards',
            ]);
    }

    public function test_admin_can_sort_cards(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson(
            '/api/admin/analytics/cards?sort=views&dir=asc'
        )
            ->assertOk()
            ->assertJsonPath('sort', 'views')
            ->assertJsonPath('dir', 'asc');
    }

    public function test_invalid_sort_falls_back_to_views(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson(
            '/api/admin/analytics/cards?sort=invalid_column'
        )
            ->assertOk()
            ->assertJsonPath('sort', 'views');
    }

    public function test_admin_gets_404_for_unknown_card_stats(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson(
            '/api/admin/analytics/cards/unknown-card-uid/stats'
        )->assertNotFound();
    }

    public function test_regular_user_cannot_access_cards_list(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/admin/analytics/cards')
            ->assertForbidden();
    }

    public function test_guest_cannot_access_card_stats(): void
    {
        $this->getJson(
            '/api/admin/analytics/cards/example-uid/stats'
        )->assertUnauthorized();
    }


    public function test_overview_counts_real_events_correctly(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $card = Card::create([
            'user_id' => $admin->id,
            'uid' => 'analytics-overview-card',
            'label' => 'Overview Test',
            'status' => 'active',
        ]);

        CardEvent::create([
            'card_id' => $card->id,
            'event' => 'view',
            'session_id' => 'session-a',
        ]);

        CardEvent::create([
            'card_id' => $card->id,
            'event' => 'view',
            'session_id' => 'session-a',
        ]);

        CardEvent::create([
            'card_id' => $card->id,
            'event' => 'view',
            'session_id' => 'session-b',
        ]);

        CardEvent::create([
            'card_id' => $card->id,
            'event' => 'click_social_instagram',
            'social_key' => 'instagram',
            'session_id' => 'session-a',
        ]);

        ContactLead::create([
            'card_id' => $card->id,
            'name' => 'Test Client',
            'phone' => '0888000000',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/analytics/overview?days=30')
            ->assertOk()
            ->assertJsonPath('totals.views', 3)
            ->assertJsonPath('totals.unique_sessions', 2)
            ->assertJsonPath('totals.social_clicks', 1)
            ->assertJsonPath('totals.leads', 1)
            ->assertJsonPath('social.breakdown.0.social', 'instagram')
            ->assertJsonPath('social.breakdown.0.count', 1);
    }

    public function test_card_stats_only_counts_selected_card(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $firstCard = Card::create([
            'user_id' => $admin->id,
            'uid' => 'analytics-first-card',
            'label' => 'First Card',
            'status' => 'active',
        ]);

        $secondCard = Card::create([
            'user_id' => $admin->id,
            'uid' => 'analytics-second-card',
            'label' => 'Second Card',
            'status' => 'active',
        ]);

        CardEvent::create([
            'card_id' => $firstCard->id,
            'event' => 'view',
            'session_id' => 'first-session',
        ]);

        CardEvent::create([
            'card_id' => $firstCard->id,
            'event' => 'click_call',
            'session_id' => 'first-session',
        ]);

        CardEvent::create([
            'card_id' => $secondCard->id,
            'event' => 'view',
            'session_id' => 'second-session',
        ]);

        CardEvent::create([
            'card_id' => $secondCard->id,
            'event' => 'view',
            'session_id' => 'second-session',
        ]);

        ContactLead::create([
            'card_id' => $firstCard->id,
            'name' => 'First Client',
            'phone' => '0888111111',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson(
            '/api/admin/analytics/cards/analytics-first-card/stats?days=30'
        )
            ->assertOk()
            ->assertJsonPath('card.uid', 'analytics-first-card')
            ->assertJsonPath('card.owner.email', $admin->email)
            ->assertJsonPath('totals.views', 1)
            ->assertJsonPath('totals.unique_sessions', 1)
            ->assertJsonPath('totals.click_call', 1)
            ->assertJsonPath('totals.leads', 1)
            ->assertJsonPath('totals.social_clicks', 0);
    }

    public function test_cards_search_and_sort_with_real_data(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $firstCard = Card::create([
            'user_id' => $admin->id,
            'uid' => 'analytics-alpha',
            'label' => 'Alpha Business',
            'status' => 'active',
        ]);

        $secondCard = Card::create([
            'user_id' => $admin->id,
            'uid' => 'analytics-beta',
            'label' => 'Beta Business',
            'status' => 'active',
        ]);

        CardEvent::create([
            'card_id' => $firstCard->id,
            'event' => 'view',
            'session_id' => 'alpha-session',
        ]);

        foreach (range(1, 3) as $index) {
            CardEvent::create([
                'card_id' => $secondCard->id,
                'event' => 'view',
                'session_id' => 'beta-session-' . $index,
            ]);
        }

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/analytics/cards?q=Alpha')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonCount(1, 'cards')
            ->assertJsonPath('cards.0.uid', 'analytics-alpha')
            ->assertJsonPath('cards.0.stats.views', 1);

        $this->getJson(
            '/api/admin/analytics/cards?sort=views&dir=desc'
        )
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('cards.0.uid', 'analytics-beta')
            ->assertJsonPath('cards.0.stats.views', 3)
            ->assertJsonPath('cards.1.uid', 'analytics-alpha')
            ->assertJsonPath('cards.1.stats.views', 1);
    }
}
