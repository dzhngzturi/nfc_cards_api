<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\ContactLead;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_access_admin_users(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_admin_users(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Public User',
            'email' => 'public@example.com',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
        ])->assertStatus(404);

        $this->assertDatabaseMissing('users', ['email' => 'public@example.com']);
    }

    public function test_admin_can_list_users(): void
    {
        $this->admin();
        $this->getJson('/api/admin/users')->assertOk()->assertJsonStructure(['users']);
    }

    public function test_admin_creates_profile_for_client_with_supplied_password(): void
    {
        $this->admin();

        $password = 'SecurePassword123!';

        $this->postJson('/api/admin/users', [
            'name' => 'Ivan Petrov',
            'email' => 'ivan@example.com',
            'password' => $password,
        ])->assertCreated()
            ->assertJsonPath('user.role', 'user')
            ->assertJsonMissingPath('temporary_password');

        $user = User::where('email', 'ivan@example.com')->firstOrFail();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'full_name' => 'Ivan Petrov',
        ]);
        $this->assertSame(1, $user->profile()->count());
    }

    public function test_admin_can_create_client_with_supplied_password(): void
    {
        $this->admin();

        $this->postJson('/api/admin/users', [
            'name' => 'Maria Petrova',
            'email' => 'maria@example.com',
            'password' => 'VerySecurePassword123!',
            'role' => 'user',
        ])->assertCreated()->assertJsonMissingPath('temporary_password');

        $user = User::where('email', 'maria@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('VerySecurePassword123!', $user->password));
        $this->assertNotSame('VerySecurePassword123!', $user->password);
    }

    public function test_admin_cannot_create_another_admin_through_client_endpoint(): void
    {
        $this->admin();

        $this->postJson('/api/admin/users', [
            'name' => 'New Admin',
            'email' => 'new-admin@example.com',
            'password' => 'SecurePassword123!',
            'role' => 'admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'new-admin@example.com']);
    }

    public function test_admin_cannot_create_duplicate_email(): void
    {
        $this->admin();
        User::factory()->create(['email' => 'existing@example.com']);

        $this->postJson('/api/admin/users', [
            'name' => 'Duplicate',
            'email' => 'existing@example.com',
            'password' => 'SecurePassword123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_admin_can_update_client_without_changing_role(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);

        $this->putJson("/api/admin/users/{$client->id}", [
            'name' => 'Updated Client',
        ])->assertOk()->assertJsonPath('name', 'Updated Client');

        $this->assertDatabaseHas('users', [
            'id' => $client->id,
            'role' => 'user',
            'name' => 'Updated Client',
        ]);
    }

    public function test_admin_cannot_promote_client_to_admin(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);

        $this->putJson("/api/admin/users/{$client->id}", [
            'role' => 'admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertDatabaseHas('users', ['id' => $client->id, 'role' => 'user']);
    }

    public function test_admin_cannot_modify_admin_account_through_client_endpoint(): void
    {
        $this->admin();
        $otherAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->putJson("/api/admin/users/{$otherAdmin->id}", [
            'name' => 'Changed Admin',
        ])->assertForbidden();
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = $this->admin();
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_cannot_delete_another_admin(): void
    {
        $this->admin();
        $otherAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->deleteJson("/api/admin/users/{$otherAdmin->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id]);
    }

    public function test_admin_cannot_delete_client_with_assigned_card(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);
        $card = Card::create([
            'user_id' => $client->id,
            'uid' => 'assigned-nfc-card',
            'label' => 'Assigned card',
            'status' => 'active',
        ]);

        $this->deleteJson("/api/admin/users/{$client->id}")->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $client->id]);
        $this->assertDatabaseHas('cards', ['id' => $card->id]);
    }

    public function test_admin_can_delete_client_without_cards(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);

        $this->deleteJson("/api/admin/users/{$client->id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $client->id]);
    }

    public function test_admin_cannot_delete_client_with_orders(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);
        $order = Order::create([
            'user_id' => $client->id,
            'status' => 'completed',
            'payment_status' => 'paid',
            'total_cents' => 5000,
            'customer_name' => $client->name,
            'customer_email' => $client->email,
        ]);

        $this->deleteJson("/api/admin/users/{$client->id}")->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $client->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => $client->id]);
    }

    public function test_admin_cannot_delete_client_with_subscriptions(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);
        $profile = $client->profile()->firstOrCreate([], [
            'full_name' => $client->name,
            'slug' => 'test-client-' . $client->id,
        ]);
        $subscription = Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subYears(2),
            'ends_at' => now()->subYear(),
        ]);

        $this->deleteJson("/api/admin/users/{$client->id}")->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $client->id]);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id, 'profile_id' => $profile->id]);
    }

    public function test_admin_cannot_delete_client_with_contact_leads(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);
        $profile = $client->profile()->firstOrCreate([], [
            'full_name' => $client->name,
            'slug' => 'test-client-' . $client->id,
        ]);
        $lead = ContactLead::create([
            'profile_id' => $profile->id,
            'name' => 'Test Contact',
            'phone' => '0888123456',
            'email' => 'contact@example.com',
            'source' => 'public_card',
        ]);

        $this->deleteJson("/api/admin/users/{$client->id}")->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $client->id]);
        $this->assertDatabaseHas('contact_leads', ['id' => $lead->id, 'profile_id' => $profile->id]);
    }

    public function test_deleting_client_revokes_access_tokens(): void
    {
        $this->admin();
        $client = User::factory()->create(['role' => 'user']);
        $token = $client->createToken('test-token')->accessToken;

        $this->deleteJson("/api/admin/users/{$client->id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $client->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }
}
