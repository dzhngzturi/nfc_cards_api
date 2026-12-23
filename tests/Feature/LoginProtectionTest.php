<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function login(mixed $email, mixed $password)
    {
        return $this->postJson('/api/login', [
            'email' => $email,
            'password' => $password,
        ]);
    }

    public static function invalidLoginPasswords(): array
    {
        return [
            'boolean' => [true],
            'integer' => [123456],
            'array' => [['password']],
            'null' => [null],
            'NUL byte' => ["password\0suffix"],
            'oversized' => [str_repeat('a', 4097)],
            'oversized UTF-8' => [str_repeat('я', 2049)],
        ];
    }

    #[DataProvider('invalidLoginPasswords')]
    public function test_invalid_password_payloads_are_validation_errors(mixed $password): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('existing')->accessToken;

        $this->login($user->email, $password)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_invalid_email_payload_is_a_validation_error(): void
    {
        $this->login(['email@example.test'], 'password')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_legacy_short_password_still_allows_login_and_rotates_tokens(): void
    {
        $user = User::factory()->create(['password' => 'password']);
        $old = $user->createToken('old')->accessToken;

        $this->login($user->email, 'password')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token', 'user']);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $old->id]);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_legacy_password_longer_than_72_bytes_remains_usable(): void
    {
        // Simulate a historically stored bcrypt credential, without asking the
        // current hashing implementation to accept an oversized new password.
        $prefix = str_repeat('A', 72);
        $user = User::factory()->create(['password' => $prefix]);

        $this->login($user->email, $prefix . 'legacy suffix')->assertOk();
    }

    public function test_wrong_unknown_and_inactive_accounts_receive_the_same_error(): void
    {
        $active = User::factory()->create(['password' => 'password']);
        $inactive = User::factory()->create(['password' => 'password']);
        $inactive->forceFill(['is_active' => false])->save();

        $wrong = $this->login($active->email, 'incorrect')->assertUnprocessable();
        $unknown = $this->login('unknown@example.test', 'incorrect')->assertUnprocessable();
        $disabled = $this->login($inactive->email, 'password')->assertUnprocessable();

        $this->assertSame($wrong->json('errors'), $unknown->json('errors'));
        $this->assertSame($wrong->json('errors'), $disabled->json('errors'));
        $this->assertSame(0, $active->tokens()->count());
        $this->assertSame(0, $inactive->tokens()->count());
    }

    public function test_email_and_ip_limit_is_case_insensitive_and_expires(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.test',
            'password' => 'password',
        ]);
        $other = User::factory()->create(['password' => 'password']);

        for ($i = 0; $i < 5; $i++) {
            $email = $i % 2 === 0 ? $user->email : strtoupper($user->email);
            $this->login($email, 'wrong-password')->assertUnprocessable();
        }

        $this->login($user->email, 'password')
            ->assertStatus(429)
            ->assertHeader('Retry-After');
        $this->assertSame(0, $user->tokens()->count());

        // The per-email/IP bucket must not immediately lock other users.
        $this->login($other->email, 'password')->assertOk();

        $this->travel(61)->seconds();
        try {
            $this->login($user->email, 'password')->assertOk();
        } finally {
            $this->travelBack();
        }
    }

    public function test_ip_limit_applies_across_different_emails(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->login("unknown-$i@example.test", 'wrong-password')
                ->assertUnprocessable();
        }

        $user = User::factory()->create(['password' => 'password']);

        $this->login($user->email, 'password')
            ->assertStatus(429)
            ->assertHeader('Retry-After');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_same_account_can_login_from_a_different_ip(): void
    {
        $user = User::factory()->create(['password' => 'password']);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);

        for ($i = 0; $i < 5; $i++) {
            $this->login($user->email, 'wrong-password')->assertUnprocessable();
        }

        $this->login($user->email, 'password')->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->login($user->email, 'password')->assertOk();
    }

    public function test_logo_upload_rate_limit_does_not_consume_login_budget(): void
    {
        $user = User::factory()->create(['password' => 'password']);

        // Missing file requests are still counted by the upload throttle.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/public/product-logo-upload', [])
                ->assertUnprocessable();
        }
        $this->postJson('/api/public/product-logo-upload', [])->assertStatus(429);

        for ($i = 0; $i < 4; $i++) {
            $this->login($user->email, 'wrong-password')->assertUnprocessable();
        }
        $this->login($user->email, 'password')->assertOk();
    }
}
