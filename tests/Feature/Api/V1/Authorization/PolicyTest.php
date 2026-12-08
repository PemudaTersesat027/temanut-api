<?php

namespace Tests\Feature\Api\V1\Authorization;

use App\Models\Comment;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Policies\CommentPolicy;
use App\Policies\GroupPolicy;
use App\Policies\PostPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_and_post_policy_require_current_membership(): void
    {
        $author = User::factory()->create();
        $outsider = User::factory()->create();
        $group = Group::factory()->create(['privacy' => 'private']);
        $membership = $group->memberships()->create(['user_id' => $author->id, 'role' => 'member', 'status' => 'active']);
        $post = Post::factory()->create(['author_id' => $author->id, 'group_id' => $group->id, 'visibility' => 'group']);
        $comment = Comment::factory()->create(['author_id' => $author->id, 'post_id' => $post->id]);
        $this->assertTrue(app(GroupPolicy::class)->view($author, $group));
        $this->assertFalse(app(GroupPolicy::class)->view($outsider, $group));
        $this->assertTrue(app(PostPolicy::class)->update($author, $post));
        $this->assertTrue(app(CommentPolicy::class)->update($author, $comment));
        $membership->delete();
        $this->assertFalse(app(GroupPolicy::class)->view($author, $group));
        $this->assertFalse(app(PostPolicy::class)->update($author, $post));
        $this->assertFalse(app(CommentPolicy::class)->update($author, $comment));
    }
}
