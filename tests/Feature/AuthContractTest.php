<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

class AuthContractTest extends TestCase
{
    use RefreshDatabase;

    public static function accountTypes(): array
    {
        return [
            'customer' => ['user', ['users.manage'], []],
            'staff with permissions' => ['admin', ['users.manage', 'cards.manage'], ['users.manage', 'cards.manage']],
            'legacy staff without permissions' => ['admin', null, []],
            'super admin' => ['super_admin', ['users.manage'], []],
        ];
    }

    #[DataProvider('accountTypes')]
    public function test_login_and_me_expose_the_same_existing_user_contract(
        string $role,
        ?array $storedPermissions,
        array $expectedPermissions
    ): void {
        $password = 'SecureTestPassword123!';
        $user = User::factory()->create([
            'role' => $role,
            'password' => $password,
        ]);
        $user->forceFill(['permissions' => $storedPermissions])->save();

        $expected = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role,
            'permissions' => $expectedPermissions,
        ];

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertOk();

        $token = $login->json('token');
        $this->assertIsString($token);
        $this->assertNotSame('', $token);
        $login->assertExactJson([
            'token' => $token,
            'user' => $expected,
        ]);
        $this->assertSame(1, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertExactJson($expected);
    }

    public function test_logout_revokes_all_tokens_of_current_user_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $token = $user->createToken('current')->plainTextToken;
        $user->createToken('other-device');
        $otherTokenId = $other->createToken('other-account')->accessToken->id;

        $this->withToken($token)->postJson('/api/logout')
            ->assertOk()
            ->assertExactJson(['message' => 'Logged out']);

        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherTokenId]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_and_logout_require_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_application_controller_routes_have_public_actions(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_starts_with($action, 'App\\Http\\Controllers\\')) {
                continue;
            }

            [$controller, $method] = array_pad(explode('@', $action, 2), 2, '__invoke');

            $this->assertTrue(class_exists($controller), $action);
            $this->assertTrue(method_exists($controller, $method), $action);
            $this->assertTrue((new ReflectionMethod($controller, $method))->isPublic(), $action);
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }
}
