<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountPasswordValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
    }

    private function payload(string $role, mixed $password): array
    {
        $data = [
            'name' => 'New account',
            'email' => "$role@example.test",
            'password' => $password,
        ];

        if ($role === 'staff') {
            $data['permissions'] = [];
        }

        return $data;
    }

    public static function invalidPasswords(): array
    {
        return [
            'too short' => ['Abcd1234567'],
            'too short despite UTF-8 bytes' => [str_repeat('я', 11)],
            '73 ASCII bytes' => [str_repeat('a', 73)],
            '74 UTF-8 bytes' => [str_repeat('я', 37)],
            'boolean' => [true],
            'integer' => [123456789012],
            'array' => [['SomePassword123']],
            'NUL byte' => ["StrongPassword123\0suffix"],
            'spaces only' => [str_repeat(' ', 12)],
        ];
    }

    #[DataProvider('invalidPasswords')]
    public function test_both_account_types_reject_invalid_new_passwords(mixed $password): void
    {
        foreach (['users', 'staff'] as $role) {
            $data = $this->payload($role, $password);

            $this->postJson("/api/admin/$role", $data)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');

            $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        }
    }

    public static function validPasswords(): array
    {
        return [
            '12 character minimum' => ['Abcd12345678'],
            '72 ASCII bytes' => [str_repeat('A', 72)],
            '72 UTF-8 bytes' => [str_repeat('я', 36)],
            'leading and trailing spaces are preserved' => ['  MyPassword123  '],
        ];
    }

    #[DataProvider('validPasswords')]
    public function test_both_account_types_hash_valid_passwords_without_truncating_or_trimming(string $password): void
    {
        foreach (['users', 'staff'] as $role) {
            $data = $this->payload($role, $password);

            $response = $this->postJson("/api/admin/$role", $data)->assertCreated();
            $response->assertJsonMissingPath($role === 'staff' ? 'staff.password' : 'user.password')
                ->assertJsonMissingPath('temporary_password');

            $user = User::where('email', $data['email'])->firstOrFail();
            $this->assertNotSame($password, $user->password);
            $this->assertTrue(Hash::check($password, $user->password));
        }
    }

    public function test_a_hash_shaped_password_is_treated_as_literal_plaintext(): void
    {
        $password = Hash::make('A different password');

        foreach (['users', 'staff'] as $role) {
            $data = $this->payload($role, $password);
            $this->postJson("/api/admin/$role", $data)->assertCreated();

            $user = User::where('email', $data['email'])->firstOrFail();
            $this->assertNotSame($password, $user->password);
            $this->assertTrue(Hash::check($password, $user->password));
            $this->assertFalse(Hash::check('A different password', $user->password));
        }
    }

    public static function missingPasswordCases(): array
    {
        return [
            'omitted' => ['omitted'],
            'null' => ['null'],
            'empty string' => ['empty'],
        ];
    }

    #[DataProvider('missingPasswordCases')]
    public function test_password_is_required_for_both_account_types(string $case): void
    {
        foreach (['users', 'staff'] as $role) {
            $data = $this->payload($role, $case === 'empty' ? '' : null);

            if ($case === 'omitted') {
                unset($data['password']);
            }

            $this->postJson("/api/admin/$role", $data)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');

            $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        }
    }
}
