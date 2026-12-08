<?php

namespace Tests\Feature\Api\V1\Posts;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PollTest extends TestCase
{
    use RefreshDatabase;

    public function test_poll_has_stable_options_and_one_active_vote_per_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $post = $this->withToken($token)->postJson('/api/v1/posts', [
            'body' => 'Pilih metode belajar',
            'kind' => 'poll',
            'category' => 'general',
            'visibility' => 'public',
            'poll' => ['question' => 'Mana?', 'options' => ['Buku', 'Video']],
        ])->assertCreated()->json('data.post');
        $this->assertCount(2, $post['poll']['options']);
        $this->assertStringStartsWith('opt_', $post['poll']['options'][0]['id']);
        $url = '/api/v1/posts/'.$post['id'].'/poll-vote';
        $first = $post['poll']['options'][0]['id'];
        $second = $post['poll']['options'][1]['id'];

        $this->withToken($token)->putJson($url, ['option_id' => $first])
            ->assertOk()->assertJsonPath('data.poll.viewer_vote_id', $first)->assertJsonPath('data.poll.total_votes', 1);
        $this->withToken($token)->putJson($url, ['option_id' => $first])
            ->assertOk()->assertJsonPath('data.poll.total_votes', 1);
        $this->withToken($token)->putJson($url, ['option_id' => $second])
            ->assertOk()->assertJsonPath('data.poll.viewer_vote_id', $second)->assertJsonPath('data.poll.total_votes', 1);
        $this->assertDatabaseCount('poll_votes', 1);
        $this->withToken($token)->putJson($url, ['option_id' => 'opt_wrong'])->assertUnprocessable();
    }

    public function test_poll_options_are_required_and_closed_polls_cannot_be_voted(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $base = ['body' => 'Poll', 'kind' => 'poll', 'category' => 'general', 'visibility' => 'public'];
        $this->withToken($token)->postJson('/api/v1/posts', $base)->assertUnprocessable();
        $post = $this->withToken($token)->postJson('/api/v1/posts', $base + [
            'poll' => ['question' => 'Mana?', 'options' => ['A', 'B'], 'closes_at' => now()->addMinute()->toISOString()],
        ])->assertCreated()->json('data.post');
        $this->travel(2)->minutes();
        $this->withToken($token)->putJson('/api/v1/posts/'.$post['id'].'/poll-vote', [
            'option_id' => $post['poll']['options'][0]['id'],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('poll_votes', 0);
    }
}
