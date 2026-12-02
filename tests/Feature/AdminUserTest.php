<?php

namespace Tests\Feature;

use App\Models\Card;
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

    public function test_admin_can_create_client_with_generated_password_and_profile(): void
    {
        $this->admin();

        $response = $this->postJson('/api/admin/users', [
            'name' => 'Ivan Petrov',
            'email' => 'ivan@example.com',
        ])->assertCreated()->assertJsonPath('user.role', 'user');

        $temporaryPassword = $response->json('temporary_password');
        $this->assertIsString($temporaryPassword);
        $this->assertGreaterThanOrEqual(12, strlen($temporaryPassword));

        $user = User::where('email', 'ivan@example.com')->firstOrFail();
        $this->assertTrue(Hash::check($temporaryPassword, $user->password));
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
        ])->assertCreated()->assertJsonPath('temporary_password', null);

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
}
