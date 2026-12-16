<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\CardEvent;
use App\Models\ContactLead;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPublicAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeCard(): Card
    {
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $profile = $user->profile()->firstOrFail();

        $profile->update(['is_public' => true]);

        $card = Card::create([
            'user_id' => $user->id,
            'profile_id' => $profile->id,
            'uid' => 'customer-access-' . uniqid(),
            'label' => 'Customer Access Test Card',
            'status' => 'active',
        ]);

        Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);

        return $card;
    }

    private function changeStatus(Card $card, bool $active): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson(
            "/api/admin/users/{$card->user_id}/status",
            ['is_active' => $active]
        )->assertOk();
    }

    private function scanUrl(Card $card): string
    {
        return "/api/public/cards/{$card->uid}";
    }

    public function test_deactivated_customer_public_card_is_blocked(): void
    {
        $card = $this->makeCard();

        $this->getJson($this->scanUrl($card))
            ->assertOk();

        $this->changeStatus($card, false);

        $this->getJson($this->scanUrl($card))
            ->assertNotFound();
    }

    public function test_deactivated_customer_cannot_receive_new_leads(): void
    {
        Mail::fake();

        $card = $this->makeCard();

        $this->changeStatus($card, false);

        $this->postJson($this->scanUrl($card) . '/lead', [
            'name' => 'Test Contact',
            'phone' => '0888000000',
        ])->assertNotFound();

        $this->assertSame(
            0,
            ContactLead::where('card_id', $card->id)->count()
        );

        Mail::assertNothingSent();
    }

    public function test_deactivated_customer_cannot_receive_new_events(): void
    {
        $card = $this->makeCard();

        $this->changeStatus($card, false);

        $this->postJson($this->scanUrl($card) . '/events', [
            'event' => 'view',
            'session_id' => 'blocked-session',
        ])->assertNotFound();

        $this->assertSame(
            0,
            CardEvent::where('card_id', $card->id)->count()
        );
    }

    public function test_reactivation_restores_public_access(): void
    {
        $card = $this->makeCard();

        $this->changeStatus($card, false);

        $this->getJson($this->scanUrl($card))
            ->assertNotFound();

        $this->changeStatus($card, true);

        $this->getJson($this->scanUrl($card))
            ->assertOk()
            ->assertJsonPath('card.uid', $card->uid);
    }

    public function test_reactivation_does_not_restore_expired_subscription(): void
    {
        $card = $this->makeCard();

        Subscription::where('profile_id', $card->profile_id)
            ->update([
                'starts_at' => now()->subYear(),
                'ends_at' => now()->subDay(),
            ]);

        $this->changeStatus($card, false);
        $this->changeStatus($card, true);

        $this->getJson($this->scanUrl($card))
            ->assertForbidden()
            ->assertJsonPath('code', 'SUBSCRIPTION_REQUIRED');
    }

    public function test_status_changes_preserve_subscription_dates(): void
    {
        $card = $this->makeCard();

        $subscription = Subscription::where(
            'profile_id',
            $card->profile_id
        )->firstOrFail();

        $original = $subscription->getAttributes();

        $this->changeStatus($card, false);

        $this->assertSame(
            $original,
            $subscription->fresh()->getAttributes()
        );

        $this->changeStatus($card, true);

        $this->assertSame(
            $original,
            $subscription->fresh()->getAttributes()
        );

        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_deactivation_preserves_existing_business_data(): void
    {
        Mail::fake();

        $card = $this->makeCard();

        $this->postJson($this->scanUrl($card) . '/lead', [
            'name' => 'Existing Contact',
            'phone' => '0888000000',
        ])->assertCreated();

        $this->postJson($this->scanUrl($card) . '/events', [
            'event' => 'view',
            'session_id' => 'existing-session',
        ])->assertCreated();

        $lead = ContactLead::where('card_id', $card->id)
            ->firstOrFail();

        $event = CardEvent::where('card_id', $card->id)
            ->firstOrFail();

        $this->changeStatus($card, false);

        $this->assertDatabaseHas('users', [
            'id' => $card->user_id,
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'user_id' => $card->user_id,
            'profile_id' => $card->profile_id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('profiles', [
            'id' => $card->profile_id,
            'is_public' => true,
        ]);

        $this->assertDatabaseHas('contact_leads', [
            'id' => $lead->id,
            'card_id' => $card->id,
        ]);

        $this->assertDatabaseHas('card_events', [
            'id' => $event->id,
            'card_id' => $card->id,
        ]);
    }
}
