<?php

namespace Tests\Feature\Api\V1\Posts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InteractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_like_and_bookmark_are_idempotent_and_visible_in_post_resource(): void
    {
        $viewer = User::factory()->create();
        $post = Post::factory()->create();
        $token = $viewer->createToken('test')->plainTextToken;
        $url = "/api/v1/posts/{$post->public_id}";

        $this->withToken($token)->putJson("$url/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->withToken($token)->putJson("$url/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->withToken($token)->putJson("$url/bookmark")->assertOk()->assertJsonPath('data.viewer_has_saved', true);
        $this->withToken($token)->putJson("$url/bookmark")->assertOk()->assertJsonPath('data.viewer_has_saved', true);
        $this->assertDatabaseCount('post_likes', 1);
        $this->assertDatabaseCount('post_bookmarks', 1);
        $this->withToken($token)->getJson($url)->assertOk()
            ->assertJsonPath('data.post.viewer_has_liked', true)
            ->assertJsonPath('data.post.viewer_has_saved', true);
        $this->withToken($token)->deleteJson("$url/like")->assertOk()->assertJsonPath('data.likes_count', 0);
        $this->withToken($token)->deleteJson("$url/like")->assertOk()->assertJsonPath('data.likes_count', 0);
        $this->withToken($token)->deleteJson("$url/bookmark")->assertOk()->assertJsonPath('data.viewer_has_saved', false);
        $this->withToken($token)->deleteJson("$url/bookmark")->assertOk()->assertJsonPath('data.viewer_has_saved', false);
    }

    public function test_interactions_cannot_access_a_private_post(): void
    {
        $viewer = User::factory()->create();
        $post = Post::factory()->create(['visibility' => 'followers']);
        $this->withToken($viewer->createToken('test')->plainTextToken)
            ->putJson("/api/v1/posts/{$post->public_id}/like")->assertNotFound();
        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_share_counts_only_an_explicit_copy_link_request(): void
    {
        $viewer = User::factory()->create();
        $post = Post::factory()->create();
        $token = $viewer->createToken('test')->plainTextToken;
        $path = "/api/v1/posts/{$post->public_id}/share";
        $this->withToken($token)->postJson($path, ['target' => 'unsupported'])->assertUnprocessable();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'shares_count' => 0]);
        $this->withToken($token)->postJson($path, ['target' => 'copy_link'])->assertOk()
            ->assertJsonPath('data.shares_count', 1)->assertJsonStructure(['data' => ['share_url'], 'meta']);
    }
}
