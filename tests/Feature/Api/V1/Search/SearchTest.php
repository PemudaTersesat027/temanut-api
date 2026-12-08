<?php

namespace Tests\Feature\Api\V1\Search;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_filters_private_resources_and_requires_authentication(): void
    {
        $viewer = User::factory()->create();
        $public = Post::factory()->create(['body' => 'unik topik', 'visibility' => 'public']);
        $private = Post::factory()->create(['body' => 'unik topik', 'visibility' => 'followers']);
        Group::factory()->create(['name' => 'unik public', 'privacy' => 'public']);
        Group::factory()->create(['name' => 'unik private', 'privacy' => 'private']);
        $this->getJson('/api/v1/search?q=unik&type=posts')->assertUnauthorized();
        $token = $viewer->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/search?q=unik&type=posts')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->public_id)
            ->assertJsonMissing(['id' => $private->public_id]);
        $this->withToken($token)->getJson('/api/v1/search?q=unik&type=groups')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'unik public');
    }

    public function test_search_users_and_discussions_returns_canonical_resources(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create(['username' => 'unik_person']);
        $token = $viewer->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/search?q=unik_person&type=users')->assertOk()
            ->assertJsonPath('data.0.id', $other->public_id)->assertJsonMissingPath('data.0.email');
        $discussion = $this->withToken($token)->postJson('/api/v1/discussions', [
            'title' => 'unik question', 'body' => 'Help?', 'category' => 'discussion', 'visibility' => 'public',
        ])->assertCreated()->json('data.discussion.id');
        $this->withToken($token)->getJson('/api/v1/search?q=unik&type=discussions')
            ->assertOk()->assertJsonPath('data.0.id', $discussion);
    }
}
