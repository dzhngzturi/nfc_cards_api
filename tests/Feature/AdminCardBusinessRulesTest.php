<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCardBusinessRulesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Sanctum::actingAs($admin);
    }


    private function createCard(User $owner, string $uid, string $status = 'active'): Card
    {
        // Зареждаме профила директно от базата данни.
        $profile = $owner->profile()->firstOrFail();

        return Card::create([
            'user_id' => $owner->id,
            'profile_id' => $profile->id,
            'uid' => $uid,
            'label' => 'Test NFC card',
            'status' => $status,
        ]);
    }


    public function test_new_card_is_inactive_by_default(): void
    {
        $this->admin();
        $owner = User::factory()->create();

        $this->postJson('/api/admin/cards', [
            'user_id' => $owner->id,
            'uid' => 'inactive-default-001',
        ])->assertCreated()->assertJsonPath('status', 'inactive');

        $this->assertDatabaseHas('cards', [
            'uid' => 'inactive-default-001',
            'user_id' => $owner->id,
            'status' => 'inactive',
        ]);
    }

    public function test_admin_can_explicitly_activate_new_card(): void
    {
        $this->admin();
        $owner = User::factory()->create();

        $this->postJson('/api/admin/cards', [
            'user_id' => $owner->id,
            'uid' => 'explicit-active-001',
            'status' => 'active',
        ])->assertCreated()->assertJsonPath('status', 'active');
    }

    public function test_uid_cannot_be_changed_after_issuance(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $card = $this->createCard($owner, 'printed-uid-001');

        $this->putJson('/api/admin/cards/' . $card->id, [
            'uid' => 'different-uid-002',
        ])->assertUnprocessable()->assertJsonValidationErrors('uid');

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'uid' => 'printed-uid-001',
        ]);
    }

    public function test_deleting_card_only_deactivates_it_and_keeps_record(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $card = $this->createCard($owner, 'keep-uid-001');

        $this->deleteJson('/api/admin/cards/' . $card->id)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Card deactivated');

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'uid' => 'keep-uid-001',
            'user_id' => $owner->id,
            'profile_id' => $owner->profile()->firstOrFail()->id,
            'status' => 'inactive',
        ]);

        $this->getJson('/api/public/cards/keep-uid-001')->assertNotFound();
    }

    public function test_deactivated_card_can_be_reactivated_without_changing_uid(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $card = $this->createCard($owner, 'reactivate-uid-001', 'inactive');

        $this->putJson('/api/admin/cards/' . $card->id, [
            'status' => 'active',
        ])->assertOk()->assertJsonPath('status', 'active');

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'uid' => 'reactivate-uid-001',
            'status' => 'active',
        ]);
    }

    public function test_transfer_keeps_uid_and_assigns_new_owner_profile(): void
    {
        $this->admin();
        $firstOwner = User::factory()->create();
        $newOwner = User::factory()->create();
        $card = $this->createCard($firstOwner, 'transfer-uid-001');

        $this->putJson('/api/admin/cards/' . $card->id, [
            'user_id' => $newOwner->id,
        ])->assertOk()->assertJsonPath('user_id', $newOwner->id);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'uid' => 'transfer-uid-001',
            'user_id' => $newOwner->id,
            'profile_id' => $newOwner->profile()->firstOrFail()->id,
        ]);
    }

    public function test_card_cannot_be_created_with_another_users_profile(): void
    {
        $this->admin();

        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();

        $anotherProfile = $anotherUser
            ->profile()
            ->firstOrFail();

        $this->postJson('/api/admin/cards', [
            'user_id' => $owner->id,
            'profile_id' => $anotherProfile->id,
            'uid' => 'invalid-profile-create-001',
            'status' => 'active',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_id');

        $this->assertDatabaseMissing('cards', [
            'uid' => 'invalid-profile-create-001',
        ]);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_invalid_profile_update_preserves_original_card(): void
    {
        $this->admin();

        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();

        $card = $this->createCard(
            $owner,
            'invalid-profile-update-001',
            'inactive'
        );

        $anotherProfile = $anotherUser
            ->profile()
            ->firstOrFail();

        $this->putJson("/api/admin/cards/{$card->id}", [
            'profile_id' => $anotherProfile->id,
            'label' => 'Invalid new label',
            'status' => 'active',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_id');

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'user_id' => $owner->id,
            'profile_id' => $card->profile_id,
            'label' => 'Test NFC card',
            'status' => 'inactive',
        ]);

        $this->assertDatabaseCount('subscriptions', 0);
    }
}
