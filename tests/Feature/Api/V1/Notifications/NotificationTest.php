<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Models\AppNotification;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_are_owned_paginated_and_read_operations_are_idempotent(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $notifications = AppNotification::factory()->count(3)->create(['user_id' => $owner->id]);
        $token = $owner->createToken('owner')->plainTextToken;
        $page = $this->withToken($token)->getJson('/api/v1/notifications?limit=2')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.unread_count', 3)->assertJsonPath('meta.has_more', true);
        $this->withToken($token)->getJson('/api/v1/notifications?limit=2&cursor='.$page->json('meta.next_cursor'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', false);
        $id = $notifications[0]->public_id;
        $this->withToken($token)->putJson("/api/v1/notifications/$id/read")->assertOk()->assertJsonPath('data.read', true);
        $this->withToken($token)->putJson("/api/v1/notifications/$id/read")->assertOk()->assertJsonPath('data.read', true);
        $this->withToken($token)->getJson('/api/v1/notifications')->assertJsonPath('meta.unread_count', 2);
        app('auth')->forgetGuards();
        $this->withToken($outsider->createToken('other')->plainTextToken)
            ->putJson("/api/v1/notifications/$id/read")->assertNotFound();
        app('auth')->forgetGuards();
        $this->withToken($token)->putJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->withToken($token)->putJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_direct_message_creates_a_notification_for_the_recipient(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $senderToken = $sender->createToken('sender')->plainTextToken;
        $conversation = $this->withToken($senderToken)->postJson('/api/v1/conversations', ['participant_id' => $recipient->public_id])
            ->assertCreated()->json('data.conversation.id');
        $this->withToken($senderToken)->postJson("/api/v1/conversations/$conversation/messages", ['body' => 'private text'])->assertCreated();
        app('auth')->forgetGuards();
        $this->withToken($recipient->createToken('recipient')->plainTextToken)->getJson('/api/v1/notifications')
            ->assertOk()->assertJsonPath('data.0.type', 'message_received')
            ->assertJsonMissing(['label' => 'private text'])->assertJsonPath('meta.unread_count', 1);
    }

    public function test_follow_and_like_generate_only_one_notification_for_idempotent_retries(): void
    {
        $actor = User::factory()->create();
        $owner = User::factory()->create();
        $post = Post::factory()->create(['author_id' => $owner->id]);
        $token = $actor->createToken('actor')->plainTextToken;
        $this->withToken($token)->putJson("/api/v1/users/{$owner->public_id}/follow")->assertOk();
        $this->withToken($token)->putJson("/api/v1/users/{$owner->public_id}/follow")->assertOk();
        $this->withToken($token)->putJson("/api/v1/posts/{$post->public_id}/like")->assertOk();
        $this->withToken($token)->putJson("/api/v1/posts/{$post->public_id}/like")->assertOk();
        $this->assertDatabaseCount('app_notifications', 2);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $owner->id, 'type' => 'user_followed']);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $owner->id, 'type' => 'post_liked']);
    }

    public function test_comments_and_discussion_answers_notify_the_post_author(): void
    {
        $actor = User::factory()->create();
        $owner = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $actorToken = $actor->createToken('actor')->plainTextToken;
        $post = Post::factory()->create(['author_id' => $owner->id]);
        $discussion = $this->withToken($ownerToken)->postJson('/api/v1/discussions', [
            'title' => 'Question', 'body' => 'Help?', 'category' => 'discussion', 'visibility' => 'public',
        ])->assertCreated()->json('data.discussion.id');
        app('auth')->forgetGuards();
        $this->withToken($actorToken)->postJson("/api/v1/posts/{$post->public_id}/comments", ['body' => 'Comment'])->assertCreated();
        $this->withToken($actorToken)->postJson("/api/v1/discussions/$discussion/answers", ['body' => 'Answer'])->assertCreated();
        $this->assertDatabaseHas('app_notifications', ['user_id' => $owner->id, 'type' => 'comment_added']);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $owner->id, 'type' => 'discussion_answered']);
    }
}
