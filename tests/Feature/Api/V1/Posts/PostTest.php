<?php

namespace Tests\Feature\Api\V1\Posts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_a_post_but_cannot_set_its_author_or_moderation(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $token = $author->createToken('test')->plainTextToken;
        $response = $this->withToken($token)->postJson('/api/v1/posts', [
            'body' => 'Halo, TemanUT',
            'kind' => 'general',
            'category' => 'general',
            'visibility' => 'public',
            'author_id' => $other->id,
            'moderation_state' => 'quarantined',
        ])->assertCreated()->assertJsonPath('data.post.author.id', $author->public_id)
            ->assertJsonPath('data.post.body', 'Halo, TemanUT')
            ->assertJsonStructure(['data' => ['post' => ['id', 'likes_count', 'comments_count']], 'meta']);
        $this->assertDatabaseHas('posts', ['public_id' => $response->json('data.post.id'), 'author_id' => $author->id, 'moderation_state' => 'visible']);
    }

    public function test_body_is_required_and_unavailable_capabilities_are_not_silently_ignored(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $base = ['body' => 'Hello', 'kind' => 'general', 'category' => 'general', 'visibility' => 'public'];
        $this->withToken($token)->postJson('/api/v1/posts', array_replace($base, ['body' => '  ']))->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/posts', array_replace($base, ['attachment_ids' => ['att_unknown']]))->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/posts', array_replace($base, ['visibility' => 'group', 'group_id' => 'grp_unknown']))->assertUnprocessable();
        $this->assertDatabaseCount('posts', 0);
        $this->withToken($token)->postJson('/api/v1/posts', array_replace($base, ['body' => '@teman-ut explain this']))
            ->assertCreated()->assertJsonPath('data.ai_reply.status', 'queued');
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_private_post_access_is_masked_and_only_author_can_edit_or_delete(): void
    {
        $author = User::factory()->create();
        $follower = User::factory()->create();
        $other = User::factory()->create();
        $follower->following()->attach($author);
        $post = Post::factory()->create(['author_id' => $author->id, 'visibility' => 'followers']);
        $authorToken = $author->createToken('author')->plainTextToken;
        $followerToken = $follower->createToken('follower')->plainTextToken;
        $otherToken = $other->createToken('other')->plainTextToken;
        $path = "/api/v1/posts/{$post->public_id}";
        $this->getJson($path)->assertUnauthorized();
        $this->withToken($otherToken)->getJson($path)->assertNotFound();
        app('auth')->forgetGuards();
        $this->withToken($followerToken)->getJson($path)->assertOk();
        $this->withToken($followerToken)->patchJson($path, ['body' => 'not mine'])->assertForbidden();
        app('auth')->forgetGuards();
        $this->withToken($authorToken)->patchJson($path, ['body' => 'Edited'])->assertOk()->assertJsonPath('data.post.body', 'Edited');
        $this->withToken($authorToken)->deleteJson($path)->assertOk()->assertJsonPath('data.deleted', true);
        $this->withToken($authorToken)->getJson($path)->assertNotFound();
    }

    public function test_profile_post_count_includes_only_posts_visible_to_the_viewer(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        Post::factory()->create(['author_id' => $author->id]);
        Post::factory()->create(['author_id' => $author->id, 'visibility' => 'followers']);
        Post::factory()->create(['author_id' => $author->id, 'moderation_state' => 'quarantined']);
        $token = $viewer->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson("/api/v1/users/{$author->username}")
            ->assertOk()->assertJsonPath('data.user.posts_count', 1);
        $viewer->following()->attach($author);
        $this->withToken($token)->getJson("/api/v1/users/{$author->username}")
            ->assertOk()->assertJsonPath('data.user.posts_count', 2);
    }
}
