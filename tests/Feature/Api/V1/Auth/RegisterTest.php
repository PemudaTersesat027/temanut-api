<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_with_valid_data(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'email' => 'Budi@Example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Registrasi berhasil.')
            ->assertJsonPath('data.user.full_name', 'Budi Santoso')
            ->assertJsonPath('data.user.username', 'budi.santoso')
            ->assertJsonPath('data.user.email', 'budi@example.com')
            ->assertJsonMissingPath('data.user.password');

        $user = User::firstWhere('email', 'budi@example.com');

        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertNotSame('rahasia123', $user->password);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertStatus(409)
            ->assertJsonValidationErrors('email');
    }

    public function test_register_rejects_duplicate_username(): void
    {
        User::factory()->create(['username' => 'budi.santoso']);

        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Budi Santoso',
            'username' => 'Budi.Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertStatus(409)
            ->assertJsonValidationErrors('username');
    }

    public function test_register_rejects_weak_or_unconfirmed_password(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'email' => 'budi@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_register_rejects_username_with_invalid_characters(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Budi Santoso',
            'username' => '<script>alert(1)</script>',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_register_rejects_script_tags_in_full_name(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => '<script>alert(1)</script>',
            'username' => 'budi.santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('full_name');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_does_not_allow_mass_assignment_of_unknown_fields(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'is_admin' => true,
        ])->assertCreated();

        $this->assertArrayNotHasKey('is_admin', User::firstOrFail()->getAttributes());
    }
}
