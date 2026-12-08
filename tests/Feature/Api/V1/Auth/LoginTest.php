<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function existingUser(): User
    {
        return User::factory()->create([
            'full_name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);
    }

    public function test_user_can_login_with_email_and_receives_token(): void
    {
        $user = $this->existingUser();

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'rahasia123',
            'device_name' => 'Pixel 9',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Login berhasil.')
            ->assertJsonPath('data.user.id', $user->public_id)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonStructure([
                'data' => ['user', 'token', 'token_type'],
            ]);

        $token = $response->json('data.token');

        $this->assertIsString($token);
        $this->assertNotNull(PersonalAccessToken::findToken($token));
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'Pixel 9',
        ]);
    }

    public function test_user_can_login_with_username(): void
    {
        $this->existingUser();

        $this->postJson('/api/v1/auth/login', [
            'login' => 'Budi.Santoso',
            'password' => 'rahasia123',
        ])->assertOk()
            ->assertJsonPath('data.user.username', 'budi.santoso');
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->existingUser();

        $this->postJson('/api/v1/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'password-salah',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Email/username atau password salah.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_fails_with_unknown_account_using_the_same_message(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'login' => 'tidak-ada@example.com',
            'password' => 'rahasia123',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Email/username atau password salah.');
    }

    public function test_login_is_not_vulnerable_to_sql_injection_payloads(): void
    {
        $this->existingUser();

        $this->postJson('/api/v1/auth/login', [
            'login' => "' OR 1=1 --",
            'password' => 'rahasia123',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_requires_login_and_password(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['login', 'password']);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->existingUser();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'login' => 'budi@example.com',
                'password' => 'password-salah',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'password-salah',
        ])->assertTooManyRequests();
    }
}
