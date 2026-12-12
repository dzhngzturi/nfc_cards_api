<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use App\Services\Subscriptions\CardSubscriptionService;

class SubscriptionActivationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Sanctum::actingAs($admin);
    }

    private function createInactiveCard(User $owner, string $uid): Card
    {
        return Card::create([
            'user_id' => $owner->id,
            'profile_id' => $owner->profile()->firstOrFail()->id,
            'uid' => $uid,
            'label' => 'Test NFC card',
            'status' => 'inactive',
        ]);
    }

    public function test_first_activation_creates_included_year(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $profile = $owner->profile()->firstOrFail();

        $card = $this->createInactiveCard($owner, 'sub-first-001');

        $this->putJson("/api/admin/cards/{$card->id}", [
            'status' => 'active',
        ])->assertOk();

        $subscription = Subscription::where('profile_id', $profile->id)
            ->where('plan', 'included_year')
            ->firstOrFail();

        $this->assertSame('active', $subscription->status);

        $this->assertEquals(
            $subscription->starts_at->copy()->addYear(),
            $subscription->ends_at
        );
    }

    public function test_reactivation_does_not_grant_another_year(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $profile = $owner->profile()->firstOrFail();

        $card = $this->createInactiveCard($owner, 'sub-repeat-001');

        $this->putJson("/api/admin/cards/{$card->id}", [
            'status' => 'active',
        ])->assertOk();

        $firstSubscription = Subscription::where(
            'profile_id',
            $profile->id
        )->firstOrFail();

        $originalEnd = $firstSubscription->ends_at->toDateTimeString();

        $this->putJson("/api/admin/cards/{$card->id}", [
            'status' => 'inactive',
        ])->assertOk();

        $this->putJson("/api/admin/cards/{$card->id}", [
            'status' => 'active',
        ])->assertOk();

        $this->assertSame(
            1,
            Subscription::where('profile_id', $profile->id)->count()
        );

        $this->assertSame(
            $originalEnd,
            $firstSubscription->fresh()->ends_at->toDateTimeString()
        );
    }

    public function test_second_card_does_not_grant_second_year(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $profile = $owner->profile()->firstOrFail();

        $first = $this->createInactiveCard($owner, 'sub-card-001');
        $second = $this->createInactiveCard($owner, 'sub-card-002');

        $this->putJson("/api/admin/cards/{$first->id}", [
            'status' => 'active',
        ])->assertOk();

        $this->putJson("/api/admin/cards/{$second->id}", [
            'status' => 'active',
        ])->assertOk();

        $this->assertSame(
            1,
            Subscription::where('profile_id', $profile->id)
                ->where('plan', 'included_year')
                ->count()
        );
    }

    public function test_deactivation_preserves_subscription(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $profile = $owner->profile()->firstOrFail();

        $card = $this->createInactiveCard($owner, 'sub-deactivate-001');

        $this->putJson("/api/admin/cards/{$card->id}", [
            'status' => 'active',
        ])->assertOk();

        $this->deleteJson("/api/admin/cards/{$card->id}")
            ->assertOk();

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'status' => 'inactive',
        ]);

        $this->assertSame(
            1,
            Subscription::where('profile_id', $profile->id)->count()
        );
    }

    public function test_inactive_card_does_not_start_subscription(): void
    {
        $this->admin();
        $owner = User::factory()->create();

        $this->postJson('/api/admin/cards', [
            'user_id' => $owner->id,
            'uid' => 'sub-inactive-001',
        ])->assertCreated();

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_creating_active_card_starts_subscription(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $profile = $owner->profile()->firstOrFail();

        $this->postJson('/api/admin/cards', [
            'user_id' => $owner->id,
            'uid' => 'sub-active-001',
            'status' => 'active',
        ])->assertCreated();

        $this->assertDatabaseHas('subscriptions', [
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
        ]);
    }
    public function test_editing_active_legacy_card_does_not_activate_subscription(): void
    {
        $this->admin();
        $card = $this->createInactiveCard(User::factory()->create(), 'legacy-edit');
        $card->update(['status' => 'active']);
        $this->putJson("/api/admin/cards/{$card->id}", ['label' => 'New label'])->assertOk();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_explicit_activation_is_idempotent(): void
    {
        $this->admin();
        $card = $this->createInactiveCard(User::factory()->create(), 'legacy-activate');
        $card->update(['status' => 'active']);
        $url = "/api/admin/cards/{$card->id}/activate-subscription";
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseHas('subscriptions', ['profile_id' => $card->profile_id, 'plan' => 'included_year']);
    }

    public function test_explicit_activation_rejects_inactive_card(): void
    {
        $this->admin();
        $card = $this->createInactiveCard(User::factory()->create(), 'legacy-inactive');
        $this->postJson("/api/admin/cards/{$card->id}/activate-subscription")->assertUnprocessable();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_regular_user_cannot_explicitly_activate_subscription(): void
    {
        $owner = User::factory()->create();
        $card = $this->createInactiveCard($owner, 'legacy-forbidden');
        $card->update(['status' => 'active']);
        Sanctum::actingAs($owner);
        $this->postJson("/api/admin/cards/{$card->id}/activate-subscription")->assertForbidden();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_service_activation_is_idempotent(): void
    {
        $owner = User::factory()->create();

        $card = $this->createInactiveCard(
            $owner,
            'service-activation-001'
        );

        $card->update(['status' => 'active']);

        $service = app(CardSubscriptionService::class);

        $service->activateIncludedSubscription($card);
        $service->activateIncludedSubscription($card);

        $this->assertDatabaseCount('subscriptions', 1);

        $this->assertDatabaseHas('subscriptions', [
            'profile_id' => $card->profile_id,
            'plan' => 'included_year',
            'status' => 'active',
        ]);
    }

    public function test_service_does_not_activate_card_without_profile(): void
    {
        $owner = User::factory()->create();

        $card = $this->createInactiveCard(
            $owner,
            'service-no-profile-001'
        );

        $card->update([
            'status' => 'active',
            'profile_id' => null,
        ]);

        app(CardSubscriptionService::class)
            ->activateIncludedSubscription($card);

        $this->assertDatabaseCount('subscriptions', 0);
    }
}
