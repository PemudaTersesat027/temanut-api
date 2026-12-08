<?php

namespace Tests\Feature\Api\V1\Discussions;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscussionTest extends TestCase
{
    use RefreshDatabase;

    public function test_discussion_answer_and_best_answer_are_persisted_with_owner_authorization(): void
    {
        $owner = User::factory()->create();
        $answerer = User::factory()->create();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $answererToken = $answerer->createToken('answerer')->plainTextToken;
        $discussion = $this->withToken($ownerToken)->postJson('/api/v1/discussions', [
            'title' => 'How to study?', 'body' => 'What works best?',
            'category' => 'discussion', 'visibility' => 'public',
        ])->assertCreated()->assertJsonPath('data.discussion.post.kind', 'question')
            ->json('data.discussion.id');
        app('auth')->forgetGuards();
        $answer = $this->withToken($answererToken)->postJson("/api/v1/discussions/$discussion/answers", ['body' => 'Try a schedule.'])
            ->assertCreated()->json('data.answer.id');
        $this->withToken($answererToken)->putJson("/api/v1/discussions/$discussion/best-answer", ['answer_id' => $answer])->assertForbidden();
        app('auth')->forgetGuards();
        $this->withToken($ownerToken)->putJson("/api/v1/discussions/$discussion/best-answer", ['answer_id' => $answer])
            ->assertOk()->assertJsonPath('data.discussion.best_answer_id', $answer);
        $this->withToken($ownerToken)->getJson("/api/v1/discussions/$discussion/answers")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_best_answer', true);
        $this->withToken($ownerToken)->getJson("/api/v1/discussions/$discussion")
            ->assertOk()->assertJsonPath('data.discussion.answers_count', 1);
        $this->withToken($ownerToken)->getJson('/api/v1/discussions?sort=unanswered')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_discussion_best_answer_must_belong_to_the_same_discussion(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $body = ['title' => 'Question', 'body' => 'Help?', 'category' => 'discussion', 'visibility' => 'public'];
        $first = $this->withToken($token)->postJson('/api/v1/discussions', $body)->assertCreated()->json('data.discussion.id');
        $second = $this->withToken($token)->postJson('/api/v1/discussions', $body)->assertCreated()->json('data.discussion.id');
        $answer = $this->withToken($token)->postJson("/api/v1/discussions/$first/answers", ['body' => 'Answer'])->assertCreated()->json('data.answer.id');
        $this->withToken($token)->putJson("/api/v1/discussions/$second/best-answer", ['answer_id' => $answer])->assertUnprocessable();
    }

    public function test_popular_discussions_are_cursor_paginated_by_answer_count(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $body = ['title' => 'Question', 'body' => 'Help?', 'category' => 'discussion', 'visibility' => 'public'];
        $first = $this->withToken($token)->postJson('/api/v1/discussions', $body)->assertCreated()->json('data.discussion.id');
        $second = $this->withToken($token)->postJson('/api/v1/discussions', $body)->assertCreated()->json('data.discussion.id');
        $this->withToken($token)->postJson("/api/v1/discussions/$first/answers", ['body' => 'One'])->assertCreated();
        $this->withToken($token)->postJson("/api/v1/discussions/$first/answers", ['body' => 'Two'])->assertCreated();
        $page = $this->withToken($token)->getJson('/api/v1/discussions?sort=popular&limit=1')
            ->assertOk()->assertJsonPath('data.0.id', $first)->assertJsonPath('meta.has_more', true);
        $this->withToken($token)->getJson('/api/v1/discussions?sort=popular&limit=1&cursor='.$page->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.id', $second)->assertJsonPath('meta.has_more', false);
    }
}
