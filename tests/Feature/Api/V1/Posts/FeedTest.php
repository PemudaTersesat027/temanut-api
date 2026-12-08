<?php

namespace Tests\Feature\Api\V1\Posts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_posts_are_present_across_all_pages_and_never_bypass_privacy(): void
    {
        $viewer = User::factory()->create();
        $official = User::factory()->create();
        $official->forceFill(['account_type' => 'official'])->save();
        $developer = User::factory()->create();
        $developer->forceFill(['account_type' => 'developer'])->save();
        $other = User::factory()->create();
        $sameTime = now()->subDay();
        Post::factory()->count(3)->create(['author_id' => $official->id, 'created_at' => $sameTime]);
        Post::factory()->count(3)->create(['author_id' => $developer->id, 'created_at' => $sameTime]);
        $hidden = Post::factory()->create(['author_id' => $official->id, 'visibility' => 'followers']);
        $quarantined = Post::factory()->create(['author_id' => $developer->id, 'moderation_state' => 'quarantined']);
        $ordinary = Post::factory()->create(['author_id' => $other->id, 'visibility' => 'public']);
        $token = $viewer->createToken('test')->plainTextToken;

        foreach (['for_you', 'latest', 'following'] as $filter) {
            $cursor = null;
            $ids = [];
            do {
                $url = "/api/v1/feed?filter=$filter&limit=2".($cursor ? "&cursor=$cursor" : '');
                $page = $this->withToken($token)->getJson($url)->assertOk();
                $ids = array_merge($ids, array_column($page->json('data'), 'id'));
                $cursor = $page->json('meta.next_cursor');
            } while ($page->json('meta.has_more'));

            $this->assertCount($filter === 'following' ? 6 : 7, $ids);
            $this->assertCount(count($ids), array_unique($ids));
            $this->assertNotContains($hidden->public_id, $ids);
            $this->assertNotContains($quarantined->public_id, $ids);
            if ($filter === 'following') {
                $this->assertNotContains($ordinary->public_id, $ids);
            }
        }
    }

    public function test_following_feed_includes_followed_followers_only_posts_and_rejects_wrong_cursor_scope(): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->create();
        $viewer->following()->attach($author);
        $post = Post::factory()->create(['author_id' => $author->id, 'visibility' => 'followers']);
        Post::factory()->count(2)->create(['author_id' => $author->id]);
        $token = $viewer->createToken('test')->plainTextToken;
        $page = $this->withToken($token)->getJson('/api/v1/feed?filter=following&limit=1')
            ->assertOk()->assertJsonPath('meta.has_more', true);
        $cursor = $page->json('meta.next_cursor');
        $this->withToken($token)->getJson("/api/v1/feed?filter=latest&cursor=$cursor")->assertStatus(400);
        $this->withToken($token)->getJson('/api/v1/feed?filter=following')->assertOk()
            ->assertJsonFragment(['id' => $post->public_id]);
    }

    public function test_post_list_uses_the_same_visibility_rules_as_the_feed(): void
    {
        $viewer = User::factory()->create();
        $public = Post::factory()->create();
        $private = Post::factory()->create(['visibility' => 'followers']);
        $token = $viewer->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/posts')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->public_id)
            ->assertJsonMissing(['id' => $private->public_id]);
    }
}
