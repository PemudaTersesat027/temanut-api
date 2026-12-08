<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use App\Notifications\ApiResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class SessionContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_issues_an_expiring_token_and_me_requires_a_bearer_token(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => $user->email,
            'password' => 'password123',
        ])->assertOk()->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['id', 'name', 'account_type']], 'meta']);

        $this->assertStringStartsWith('usr_', $response->json('data.user.id'));
        $token = $response->json('data.token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.user.id', $user->public_id);

        $this->travel(25)->hours();
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('current', ['*'], now()->addDay())->plainTextToken;
        $other = $user->createToken('other', ['*'], now()->addDay())->plainTextToken;

        $this->withToken($current)->postJson('/api/v1/auth/logout')
            ->assertOk()->assertJsonPath('data.logged_out', true);
        app('auth')->forgetGuards();
        $this->withToken($current)->getJson('/api/v1/me')->assertUnauthorized();
        app('auth')->forgetGuards();
        $this->withToken($other)->getJson('/api/v1/me')->assertOk();
    }

    public function test_api_errors_have_a_safe_envelope(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonStructure(['message', 'code', 'errors', 'request_id']);
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['message', 'code', 'errors' => ['login', 'password'], 'request_id']);
        $this->getJson('/api/v1/not-found')->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_malformed_json_is_rejected_with_a_safe_error_envelope(): void
    {
        $this->call('POST', '/api/v1/auth/login', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], '{"login":')->assertStatus(400)->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['message', 'code', 'errors', 'request_id']);
    }

    public function test_a_web_session_without_a_bearer_token_cannot_access_api_resources(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/me')
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_forgot_password_is_generic_and_reset_requires_a_valid_token(): void
    {
        config(['services.password_reset.url' => 'https://app.example.test/reset']);
        Notification::fake();
        $user = User::factory()->create(['password' => 'oldpassword123']);
        $accessToken = $user->createToken('device', ['*'], now()->addDay())->plainTextToken;
        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])
            ->assertOk()->assertExactJson($response->json());
        Notification::assertSentTo($user, ApiResetPassword::class);

        $token = Password::broker()->createToken($user);
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk();

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->withToken($accessToken)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'anotherpassword123',
            'password_confirmation' => 'anotherpassword123',
        ])->assertOk();
        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
    }

    public function test_register_ignores_privileged_account_type_and_returns_a_stable_opaque_id(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Nadia Putri',
            'username' => 'nadiaputri',
            'email' => 'nadia@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'official',
        ])->assertCreated()->assertJsonPath('data.user.account_type', 'student')
            ->assertJsonStructure(['data' => ['user' => ['id', 'name']], 'meta']);

        $this->assertStringStartsWith('usr_', $response->json('data.user.id'));
        $this->assertDatabaseHas('users', ['email' => 'nadia@example.test', 'account_type' => 'student']);
    }

    public function test_password_recovery_fails_closed_when_reset_url_is_not_configured(): void
    {
        config(['services.password_reset.url' => null]);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'someone@example.test'])
            ->assertStatus(503)->assertJsonPath('code', 'SERVICE_UNAVAILABLE');
    }

    public function test_password_recovery_does_not_disclose_account_when_mail_delivery_fails(): void
    {
        config(['services.password_reset.url' => 'https://app.example.test/reset']);
        $user = User::factory()->create();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('private transport details'));
        Log::spy();

        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk()->assertDontSee('private transport details');
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])
            ->assertOk()->assertExactJson($response->json());
        Log::shouldHaveReceived('error')->once()->with('Password reset email delivery failed.');
    }
}
