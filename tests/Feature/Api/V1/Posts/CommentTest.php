<?php

namespace Tests\Feature\Api\V1\Posts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_comments_replies_and_likes_persist_and_are_paginated(): void
    {
        $viewer = User::factory()->create();
        $post = Post::factory()->create();
        $token = $viewer->createToken('test')->plainTextToken;
        $path = "/api/v1/posts/{$post->public_id}/comments";
        $first = $this->withToken($token)->postJson($path, ['body' => 'First'])
            ->assertCreated()->assertJsonPath('data.comment.author.id', $viewer->public_id)->json('data.comment.id');
        $reply = $this->withToken($token)->postJson($path, ['body' => 'Reply', 'parent_id' => $first])
            ->assertCreated()->assertJsonPath('data.comment.parent_id', $first)->json('data.comment.id');
        $this->withToken($token)->putJson("/api/v1/comments/$reply/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->withToken($token)->putJson("/api/v1/comments/$reply/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $page = $this->withToken($token)->getJson("$path?limit=1")->assertOk()->assertJsonPath('meta.has_more', true);
        $cursor = $page->json('meta.next_cursor');
        $this->withToken($token)->getJson("$path?limit=1&cursor=$cursor")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', false);
        $this->withToken($token)->getJson("/api/v1/posts/{$post->public_id}")->assertJsonPath('data.post.comments_count', 2);
        $this->withToken($token)->deleteJson("/api/v1/comments/$reply/like")->assertOk()->assertJsonPath('data.likes_count', 0);
        $this->withToken($token)->deleteJson("/api/v1/comments/$reply")->assertOk()->assertJsonPath('data.deleted', true);
        $this->withToken($token)->getJson("/api/v1/posts/{$post->public_id}")->assertJsonPath('data.post.comments_count', 1);
    }

    public function test_comment_parent_must_belong_to_post_and_private_posts_are_masked(): void
    {
        $viewer = User::factory()->create();
        $public = Post::factory()->create();
        $private = Post::factory()->create(['visibility' => 'followers']);
        $token = $viewer->createToken('test')->plainTextToken;
        $parent = $this->withToken($token)->postJson("/api/v1/posts/{$public->public_id}/comments", ['body' => 'Hello'])
            ->assertCreated()->json('data.comment.id');
        $other = Post::factory()->create();
        $this->withToken($token)->postJson("/api/v1/posts/{$other->public_id}/comments", ['body' => 'Reply', 'parent_id' => $parent])
            ->assertUnprocessable();
        $this->withToken($token)->postJson("/api/v1/posts/{$private->public_id}/comments", ['body' => 'Secret'])->assertNotFound();
        $this->withToken($token)->getJson("/api/v1/posts/{$private->public_id}/comments")->assertNotFound();
    }

    public function test_comment_authorization_is_checked(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::factory()->create();
        $comment = $this->withToken($owner->createToken('owner')->plainTextToken)
            ->postJson("/api/v1/posts/{$post->public_id}/comments", ['body' => 'Own'])
            ->assertCreated()->json('data.comment.id');
        app('auth')->forgetGuards();
        $this->withToken($other->createToken('other')->plainTextToken)->patchJson("/api/v1/comments/$comment", ['body' => 'Changed'])->assertForbidden();
    }
}
