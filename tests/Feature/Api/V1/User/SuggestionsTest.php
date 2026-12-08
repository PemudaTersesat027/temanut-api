<?php

namespace Tests\Feature\Api\V1\User;

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggestions_exclude_self_and_followed_accounts_and_include_reasons(): void
    {
        $viewer = User::factory()->create(['study_program' => 'Manajemen']);
        $sameProgram = User::factory()->create(['study_program' => 'Manajemen']);
        $official = User::factory()->create();
        $official->forceFill(['account_type' => 'official'])->save();
        $followed = User::factory()->create(['study_program' => 'Manajemen']);
        $viewer->following()->attach($followed);
        User::factory()->create(['study_program' => 'Lainnya']);

        $token = $viewer->createToken('test', ['*'], now()->addDay())->plainTextToken;
        $result = $this->withToken($token)->getJson('/api/v1/users/suggestions?limit=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', true);
        $next = $result->json('meta.next_cursor');
        $second = $this->withToken($token)->getJson("/api/v1/users/suggestions?limit=1&cursor=$next")
            ->assertOk()->assertJsonPath('meta.has_more', false);
        $entries = array_merge($result->json('data'), $second->json('data'));
        $this->assertEqualsCanonicalizing([$sameProgram->public_id, $official->public_id], array_column(array_column($entries, 'user'), 'id'));
        $this->assertEqualsCanonicalizing(['same_study_program', 'official_account'], array_column(array_column($entries, 'reason'), 'code'));
    }

    public function test_suggestions_require_authentication(): void
    {
        $this->getJson('/api/v1/users/suggestions')->assertUnauthorized();
    }

    public function test_suggestions_can_use_shared_group_and_mutual_follower_reasons(): void
    {
        $viewer = User::factory()->create(['study_program' => null]);
        $sameGroup = User::factory()->create(['study_program' => null]);
        $mutual = User::factory()->create(['study_program' => null]);
        $commonFollower = User::factory()->create(['study_program' => null]);
        $group = Group::factory()->create(['privacy' => 'private']);
        $group->memberships()->create(['user_id' => $viewer->id, 'role' => 'member', 'status' => 'active']);
        $group->memberships()->create(['user_id' => $sameGroup->id, 'role' => 'member', 'status' => 'active']);
        $commonFollower->following()->attach([$viewer->id, $mutual->id]);

        $token = $viewer->createToken('test')->plainTextToken;
        $entries = $this->withToken($token)->getJson('/api/v1/users/suggestions')->assertOk()->json('data');
        $reasons = collect($entries)->mapWithKeys(fn ($entry) => [$entry['user']['id'] => $entry['reason']['code']]);
        $this->assertSame('same_group', $reasons[$sameGroup->public_id]);
        $this->assertSame('mutual_followers', $reasons[$mutual->public_id]);
    }
}
