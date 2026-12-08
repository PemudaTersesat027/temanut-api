<?php

namespace Tests\Feature\Api\V1\Groups;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_membership_requires_approval_and_group_posts_are_isolated(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $memberToken = $member->createToken('member')->plainTextToken;
        $outsiderToken = $outsider->createToken('outsider')->plainTextToken;

        $group = $this->withToken($ownerToken)->postJson('/api/v1/groups', [
            'name' => 'Study circle',
            'description' => 'Private group',
            'category' => 'general',
            'privacy' => 'private',
            'role' => 'member',
        ])->assertCreated()->assertJsonPath('data.group.viewer_role', 'owner')->json('data.group.id');
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->getJson("/api/v1/groups/$group")->assertNotFound();
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")
            ->assertStatus(202)->assertJsonPath('data.request_status', 'pending');
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")
            ->assertStatus(202)->assertJsonPath('data.request_status', 'pending');
        $this->withToken($memberToken)->getJson("/api/v1/groups/$group")->assertNotFound();
        app('auth')->forgetGuards();
        $this->withToken($ownerToken)->getJson("/api/v1/groups/$group/requests")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user.id', $member->public_id);
        $this->withToken($ownerToken)->putJson("/api/v1/groups/$group/requests/{$member->public_id}")
            ->assertOk()->assertJsonPath('data.approved', true);
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->getJson("/api/v1/groups/$group")->assertOk()
            ->assertJsonPath('data.group.viewer_role', 'member');
        $post = $this->withToken($memberToken)->postJson('/api/v1/posts', [
            'body' => 'Group only',
            'kind' => 'general',
            'category' => 'general',
            'visibility' => 'group',
            'group_id' => $group,
        ])->assertCreated()->assertJsonPath('data.post.group_id', $group)->json('data.post.id');
        $this->withToken($memberToken)->getJson('/api/v1/feed?filter=groups')
            ->assertOk()->assertJsonFragment(['id' => $post]);
        app('auth')->forgetGuards();
        $this->withToken($outsiderToken)->getJson("/api/v1/posts/$post")->assertNotFound();
        $this->withToken($outsiderToken)->getJson("/api/v1/groups/$group/posts")->assertNotFound();
        $this->withToken($outsiderToken)->putJson("/api/v1/groups/$group/requests/{$outsider->public_id}")->assertNotFound();
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->deleteJson("/api/v1/groups/$group/membership")->assertOk()
            ->assertJsonPath('data.viewer_is_member', false);
        $this->withToken($memberToken)->getJson("/api/v1/posts/$post")->assertNotFound();
    }

    public function test_public_group_join_is_idempotent_and_owner_cannot_leave(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $memberToken = $member->createToken('member')->plainTextToken;
        $group = $this->withToken($ownerToken)->postJson('/api/v1/groups', [
            'name' => 'Public circle', 'description' => 'Group', 'category' => 'general', 'privacy' => 'public',
        ])->assertCreated()->json('data.group.id');
        $this->withToken($ownerToken)->deleteJson("/api/v1/groups/$group/membership")->assertUnprocessable();
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")->assertOk()->assertJsonPath('data.viewer_is_member', true);
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")->assertOk()->assertJsonPath('data.viewer_is_member', true);
        $this->withToken($memberToken)->patchJson("/api/v1/groups/$group", ['name' => 'Hijacked'])->assertForbidden();
        $this->assertDatabaseCount('group_memberships', 2);
    }

    public function test_archiving_a_group_removes_its_posts_from_all_views(): void
    {
        $owner = User::factory()->create();
        $token = $owner->createToken('owner')->plainTextToken;
        $group = $this->withToken($token)->postJson('/api/v1/groups', [
            'name' => 'Archive', 'category' => 'general', 'privacy' => 'public',
        ])->assertCreated()->json('data.group.id');
        $post = $this->withToken($token)->postJson('/api/v1/posts', [
            'body' => 'Hidden after archive', 'kind' => 'general', 'category' => 'general',
            'visibility' => 'group', 'group_id' => $group,
        ])->assertCreated()->json('data.post.id');
        $this->withToken($token)->deleteJson("/api/v1/groups/$group")->assertOk();
        $this->withToken($token)->getJson("/api/v1/posts/$post")->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/feed?filter=groups')->assertOk()
            ->assertJsonMissing(['id' => $post]);
        $this->withToken($token)->getJson("/api/v1/groups/$group")->assertNotFound();
    }

    public function test_only_owner_can_promote_a_member_and_admin_can_manage_group(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $memberToken = $member->createToken('member')->plainTextToken;
        $group = $this->withToken($ownerToken)->postJson('/api/v1/groups', [
            'name' => 'Roles', 'category' => 'general', 'privacy' => 'public',
        ])->assertCreated()->json('data.group.id');
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/membership")->assertOk();
        $this->withToken($memberToken)->putJson("/api/v1/groups/$group/members/{$member->public_id}/role", ['role' => 'admin'])->assertForbidden();
        app('auth')->forgetGuards();
        $this->withToken($ownerToken)->putJson("/api/v1/groups/$group/members/{$member->public_id}/role", ['role' => 'admin'])
            ->assertOk()->assertJsonPath('data.role', 'admin');
        $this->withToken($ownerToken)->putJson("/api/v1/groups/$group/members/{$owner->public_id}/role", ['role' => 'member'])->assertUnprocessable();
        app('auth')->forgetGuards();
        $this->withToken($memberToken)->patchJson("/api/v1/groups/$group", ['name' => 'Updated by admin'])->assertOk();
        $this->withToken($memberToken)->deleteJson("/api/v1/groups/$group")->assertForbidden();
    }
}
