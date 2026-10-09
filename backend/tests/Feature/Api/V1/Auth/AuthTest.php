<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email' => 'cashier@example.com', 'password' => 'secret-pass-1']);
    }

    public function test_login_returns_token_and_user(): void
    {
        $this->user();

        $this->postJson('/api/v1/auth/login', ['email' => 'cashier@example.com', 'password' => 'secret-pass-1'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'cashier@example.com')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['id', 'name', 'email']]]);
    }

    public function test_login_with_wrong_password_returns_401_envelope(): void
    {
        $this->user();

        $this->postJson('/api/v1/auth/login', ['email' => 'cashier@example.com', 'password' => 'nope'])
            ->assertUnauthorized()
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.']);
    }

    public function test_login_with_unknown_email_returns_same_401(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'ghost@example.com', 'password' => 'x'])
            ->assertUnauthorized()
            ->assertJson(['success' => false]);
    }

    public function test_login_validates_input(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJson(['success' => false])
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited(): void
    {
        RateLimiter::clear('cashier@example.com|127.0.0.1');
        $this->user();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'cashier@example.com', 'password' => 'bad'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'cashier@example.com', 'password' => 'bad'])
            ->assertStatus(429)
            ->assertJson(['success' => false, 'message' => 'Too many requests.']);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.']);
    }

    public function test_me_returns_current_user_with_token(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $this->user()->email, 'password' => 'secret-pass-1',
        ])->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'cashier@example.com');
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = $this->user();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->user();
        $token = $user->createToken('mobile')->plainTextToken;
        $user->tokens()->update(['created_at' => now()->subDays(31)]);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_protected_routes_return_401_envelope_even_without_json_accept_header(): void
    {
        $this->call('GET', '/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->call('GET', '/api/v1/realtime/config')->assertStatus(401);
    }
}
