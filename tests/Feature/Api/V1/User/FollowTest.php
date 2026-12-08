<?php

namespace Tests\Feature\Api\V1\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_follow_and_unfollow_are_idempotent_and_counts_are_authoritative(): void
    {
        $viewer = User::factory()->create();
        $target = User::factory()->create();
        $token = $viewer->createToken('test', ['*'], now()->addDay())->plainTextToken;
        $path = "/api/v1/users/{$target->public_id}/follow";

        $this->withToken($token)->putJson($path)->assertOk()
            ->assertJsonPath('data.followers_count', 1)->assertJsonPath('data.viewer_following_count', 1);
        $this->withToken($token)->putJson($path)->assertOk()->assertJsonPath('data.followers_count', 1);
        $this->assertDatabaseCount('user_follows', 1);
        $this->withToken($token)->deleteJson($path)->assertOk()
            ->assertJsonPath('data.followers_count', 0)->assertJsonPath('data.viewer_following_count', 0);
        $this->withToken($token)->deleteJson($path)->assertOk()->assertJsonPath('data.viewer_is_following', false);
        $this->assertDatabaseCount('user_follows', 0);
    }

    public function test_self_follow_is_rejected_and_profile_requires_authentication(): void
    {
        $user = User::factory()->create();
        $this->getJson("/api/v1/users/{$user->username}")->assertUnauthorized();
        $token = $user->createToken('test', ['*'], now()->addDay())->plainTextToken;
        $this->withToken($token)->putJson("/api/v1/users/{$user->public_id}/follow")
            ->assertUnprocessable();
    }

    public function test_profile_update_ignores_privileged_fields_and_does_not_expose_another_users_email(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $user->createToken('test', ['*'], now()->addDay())->plainTextToken;
        $this->withToken($token)->patchJson('/api/v1/me', [
            'name' => 'New Name',
            'study_program' => 'Manajemen',
            'account_type' => 'official',
            'followers_count' => 9000,
        ])->assertOk()->assertJsonPath('data.user.name', 'New Name')
            ->assertJsonPath('data.user.account_type', 'student');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'account_type' => 'student', 'study_program' => 'Manajemen']);
        $this->withToken($token)->getJson("/api/v1/users/{$other->username}")
            ->assertOk()->assertJsonMissingPath('data.user.email');
    }

    public function test_followers_use_filter_bound_cursor_pagination(): void
    {
        $viewer = User::factory()->create();
        $followers = User::factory()->count(3)->create();
        foreach ($followers as $follower) {
            $follower->following()->attach($viewer);
        }
        $token = $viewer->createToken('test', ['*'], now()->addDay())->plainTextToken;
        $path = "/api/v1/users/{$viewer->username}";
        $first = $this->withToken($token)->getJson("$path/followers?limit=2")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $cursor = $first->json('meta.next_cursor');
        $second = $this->withToken($token)->getJson("$path/followers?limit=2&cursor=$cursor")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', false);
        $this->assertNull($second->json('meta.next_cursor'));
        $this->assertCount(3, array_unique(array_merge(
            array_column($first->json('data'), 'id'),
            array_column($second->json('data'), 'id'),
        )));
        $this->withToken($token)->getJson("$path/following?limit=2&cursor=$cursor")->assertStatus(400);
        $this->withToken($token)->getJson("$path/followers?limit=51")->assertUnprocessable();
        $this->withToken($token)->getJson("$path/followers?cursor=invalid")->assertStatus(400);

        app('auth')->forgetGuards();
        $otherToken = User::factory()->create()->createToken('other', ['*'], now()->addDay())->plainTextToken;
        $this->withToken($otherToken)->getJson("$path/followers?cursor=$cursor")->assertStatus(400);
    }
}
