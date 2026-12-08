<?php

namespace Tests\Feature\Api\V1\Messaging;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_conversation_is_deduplicated_and_only_participants_can_access_messages(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $outsider = User::factory()->create();
        $aliceToken = $alice->createToken('alice')->plainTextToken;
        $bobToken = $bob->createToken('bob')->plainTextToken;
        $outsiderToken = $outsider->createToken('outsider')->plainTextToken;

        $conversation = $this->withToken($aliceToken)->postJson('/api/v1/conversations', ['participant_id' => $bob->public_id])
            ->assertCreated()->json('data.conversation.id');
        app('auth')->forgetGuards();
        $this->withToken($bobToken)->postJson('/api/v1/conversations', ['participant_id' => $alice->public_id])
            ->assertOk()->assertJsonPath('data.conversation.id', $conversation);
        $this->assertDatabaseCount('conversations', 1);
        app('auth')->forgetGuards();
        $message = $this->withToken($aliceToken)->postJson("/api/v1/conversations/$conversation/messages", ['body' => 'Halo!'])
            ->assertCreated()->assertJsonPath('data.message.sender.id', $alice->public_id)->json('data.message.id');
        app('auth')->forgetGuards();
        $this->withToken($outsiderToken)->getJson("/api/v1/conversations/$conversation/messages")->assertNotFound();
        $this->withToken($outsiderToken)->postJson("/api/v1/conversations/$conversation/messages", ['body' => 'intruder'])->assertNotFound();
        app('auth')->forgetGuards();
        $this->withToken($bobToken)->getJson("/api/v1/conversations/$conversation/messages")
            ->assertOk()->assertJsonPath('data.0.id', $message);
        $this->withToken($bobToken)->getJson('/api/v1/conversations')->assertOk()->assertJsonPath('data.0.unread_count', 1);
        $this->withToken($bobToken)->putJson("/api/v1/conversations/$conversation/read", ['through_message_id' => $message])
            ->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->withToken($bobToken)->getJson("/api/v1/conversations/$conversation/messages")
            ->assertOk()->assertJsonPath('data.0.status', 'read');
        $this->withToken($bobToken)->putJson("/api/v1/conversations/$conversation/read", ['through_message_id' => $message])
            ->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_message_attachments_are_not_accepted_until_upload_validation_exists(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $token = $alice->createToken('test')->plainTextToken;
        $id = $this->withToken($token)->postJson('/api/v1/conversations', ['participant_id' => $bob->public_id])
            ->assertCreated()->json('data.conversation.id');
        $this->withToken($token)->postJson("/api/v1/conversations/$id/messages", [
            'body' => 'hello', 'attachment_ids' => ['att_not_owned'],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_group_conversation_requires_current_group_membership(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $memberToken = $member->createToken('member')->plainTextToken;
        $group = $this->withToken($ownerToken)->postJson('/api/v1/groups', [
            'name' => 'Study', 'category' => 'general', 'privacy' => 'public',
        ])->assertCreated()->json('data.group.id');
        $conversation = $this->withToken($ownerToken)->postJson("/api/v1/groups/$group/conversation")
            ->assertCreated()->json('data.conversation.id');
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->getJson("/api/v1/conversations/$conversation/messages")->assertNotFound();
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")->assertOk();
        $this->withToken($memberToken)->postJson("/api/v1/groups/$group/conversation")->assertOk()
            ->assertJsonPath('data.conversation.id', $conversation);
        $this->withToken($memberToken)->postJson("/api/v1/conversations/$conversation/messages", ['body' => 'Group message'])->assertCreated();
        $this->withToken($memberToken)->deleteJson("/api/v1/groups/$group/membership")->assertOk();
        $this->withToken($memberToken)->getJson("/api/v1/conversations/$conversation/messages")->assertNotFound();
    }
}
