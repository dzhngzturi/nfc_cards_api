<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Card;
use App\Models\User;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CardAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createCard(User $user, string $uid): Card
    {
        return Card::create([
            'user_id' => $user->id,
            'uid' => $uid,
            'label' => 'Test Card',
            'status' => 'active',
        ]);
    }


    private function createActiveSubscription(Profile $profile): Subscription
    {
        return Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);
    }


    public function test_guest_cannot_access_private_cards(): void
    {
        $this->getJson('/api/cards')
            ->assertUnauthorized();
    }

    public function test_user_only_sees_own_cards(): void
    {
        $first = User::factory()->create(['role' => 'user']);
        $second = User::factory()->create(['role' => 'user']);

        $this->createCard($first, 'first-user-card');
        $this->createCard($second, 'second-user-card');

        Sanctum::actingAs($first);

        $this->getJson('/api/cards')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'uid' => 'first-user-card',
            ])
            ->assertJsonMissing([
                'uid' => 'second-user-card',
            ]);
    }

    public function test_user_cannot_update_another_users_card(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $card = $this->createCard($owner, 'protected-card');

        Sanctum::actingAs($other);

        $this->putJson("/api/cards/{$card->id}", [
            'label' => 'Changed by another user',
        ])->assertStatus(405);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'label' => 'Test Card',
        ]);
    }

    public function test_user_cannot_delete_another_users_card(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $card = $this->createCard($owner, 'protected-delete-card');

        Sanctum::actingAs($other);

        $this->deleteJson("/api/cards/{$card->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('cards', ['id' => $card->id]);
    }

    public function test_user_can_view_own_card_but_not_another_users_card(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $card = $this->createCard($owner, 'private-card');

        Sanctum::actingAs($owner);
        $this->getJson("/api/cards/{$card->id}")->assertOk();

        Sanctum::actingAs($other);
        $this->getJson("/api/cards/{$card->id}")->assertForbidden();
    }

    public function test_user_cannot_create_or_modify_even_own_card(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $card = $this->createCard($user, 'owned-card');
        Sanctum::actingAs($user);

        $this->postJson('/api/cards', ['uid' => 'new-card'])->assertStatus(405);
        $this->putJson("/api/cards/{$card->id}", ['label' => 'Changed'])->assertStatus(405);
        $this->deleteJson("/api/cards/{$card->id}")->assertStatus(405);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'label' => 'Test Card',
        ]);
        $this->assertDatabaseMissing('cards', ['uid' => 'new-card']);
    }

    public function test_inactive_card_cannot_be_scanned(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $card = $this->createCard($user, 'inactive-card');
        $card->update(['status' => 'inactive']);

        $this->getJson('/api/public/cards/inactive-card')
            ->assertNotFound();
    }

    public function test_admin_can_list_cards(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/cards')
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'current_page',
                'per_page',
                'total',
            ]);
    }

    public function test_regular_user_cannot_access_admin_cards(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        Sanctum::actingAs($user);

        $this->getJson('/api/admin/cards')
            ->assertForbidden();
    }


    public function test_user_cannot_create_card_with_another_users_profile(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $foreignProfile = Profile::updateOrCreate(
            ['user_id' => $other->id],
            ['full_name' => 'Other Person', 'slug' => 'foreign-profile-create']
        );

        Sanctum::actingAs($owner);

        $this->postJson('/api/cards', [
            'uid' => 'invalid-profile-card',
            'profile_id' => $foreignProfile->id,
        ])->assertStatus(405);

        $this->assertDatabaseMissing('cards', ['uid' => 'invalid-profile-card']);
    }

    public function test_user_cannot_update_card_with_another_users_profile(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $card = $this->createCard($owner, 'profile-update-card');
        $foreignProfile = Profile::updateOrCreate(
            ['user_id' => $other->id],
            ['full_name' => 'Other Person', 'slug' => 'foreign-profile-update']
        );

        Sanctum::actingAs($owner);

        $this->putJson("/api/cards/{$card->id}", [
            'profile_id' => $foreignProfile->id,
        ])->assertStatus(405);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'profile_id' => null,
        ]);
    }

    public function test_admin_cannot_assign_foreign_profile_when_creating_card(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);

        $foreignProfile = Profile::updateOrCreate(
            ['user_id' => $other->id],
            ['full_name' => 'Foreign Profile', 'slug' => 'admin-foreign-profile']
        );

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/cards', [
            'user_id' => $owner->id,
            'uid' => 'admin-invalid-profile-card',
            'profile_id' => $foreignProfile->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_id');

        $this->assertDatabaseMissing('cards', [
            'uid' => 'admin-invalid-profile-card',
        ]);
    }

    public function test_admin_cannot_transfer_card_with_foreign_profile(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $first = User::factory()->create(['role' => 'user']);
        $second = User::factory()->create(['role' => 'user']);

        $firstProfile = Profile::updateOrCreate(
            ['user_id' => $first->id],
            ['full_name' => 'First Owner', 'slug' => 'first-owner-profile']
        );

        $card = $this->createCard($first, 'transfer-protected-card');

        $card->update([
            'profile_id' => $firstProfile->id,
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/cards/{$card->id}", [
            'user_id' => $second->id,
            'profile_id' => $firstProfile->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_id');

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'user_id' => $first->id,
            'profile_id' => $firstProfile->id,
        ]);
    }


    public function test_admin_cannot_create_card_with_duplicate_uid(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $first = User::factory()->create(['role' => 'user']);
        $second = User::factory()->create(['role' => 'user']);

        $this->createCard($first, 'duplicate-uid');
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/cards', [
            'user_id' => $second->id,
            'uid' => 'duplicate-uid',
            'label' => 'Duplicate Card',
        ])->assertUnprocessable()->assertJsonValidationErrors('uid');

        $this->assertDatabaseCount('cards', 1);
    }

    public function test_public_scan_returns_correct_profile(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $profile = Profile::updateOrCreate(
            ['user_id' => $user->id],
            ['full_name' => 'Ivan Petrov', 'slug' => 'ivan-petrov-scan']
        );

        $card = $this->createCard($user, 'public-scan-card');

        $card->update([
            'profile_id' => $profile->id,
        ]);

        $this->createActiveSubscription($profile);
        $this->getJson('/api/public/cards/public-scan-card')
            ->assertOk()
            ->assertJsonPath('card.uid', 'public-scan-card')
            ->assertJsonPath('profile.id', $profile->id)
            ->assertJsonPath('profile.full_name', 'Ivan Petrov');
    }

    public function test_public_scan_updates_last_scanned_at(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $card = $this->createCard($user, 'scan-timestamp-card');
        $this->createActiveSubscription(
            $user->profile()->firstOrFail()
        );

        $this->assertNull($card->last_scanned_at);

        $this->getJson('/api/public/cards/scan-timestamp-card')
            ->assertOk();

        $card->refresh();

        $this->assertNotNull($card->last_scanned_at);
    }


    public function test_admin_can_transfer_card_to_another_user(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $first = User::factory()->create(['role' => 'user']);
        $second = User::factory()->create(['role' => 'user']);

        $newProfile = Profile::updateOrCreate(
            ['user_id' => $second->id],
            [
                'full_name' => 'New Owner',
                'slug' => 'new-owner-profile',
            ]
        );

        $card = $this->createCard($first, 'transfer-valid-card');

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/cards/{$card->id}", [
            'user_id' => $second->id,
        ])
            ->assertOk()
            ->assertJsonPath('user_id', $second->id)
            ->assertJsonPath('profile_id', $newProfile->id);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'user_id' => $second->id,
            'profile_id' => $newProfile->id,
        ]);
    }

    public function test_admin_can_transfer_card_to_user_without_profile(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $first = User::factory()->create(['role' => 'user']);
        $second = User::factory()->create(['role' => 'user']);

        Profile::where('user_id', $second->id)->delete();
        $second->unsetRelation('profile');

        $card = $this->createCard($first, 'transfer-no-profile');

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/cards/{$card->id}", [
            'user_id' => $second->id,
        ])
            ->assertOk()
            ->assertJsonPath('user_id', $second->id)
            ->assertJsonPath('profile_id', null);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'user_id' => $second->id,
            'profile_id' => null,
        ]);
    }

    public function test_admin_can_clear_card_profile(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $owner = User::factory()->create(['role' => 'user']);

        $profile = Profile::updateOrCreate(
            ['user_id' => $owner->id],
            ['full_name' => 'Card Owner', 'slug' => 'card-owner-clear-profile']
        );

        $card = $this->createCard($owner, 'clear-card-profile');
        $card->update(['profile_id' => $profile->id]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/cards/{$card->id}", [
            'profile_id' => null,
        ])
            ->assertOk()
            ->assertJsonPath('profile_id', null);

        $this->assertDatabaseHas('cards', [
            'id' => $card->id,
            'profile_id' => null,
        ]);
    }
}
