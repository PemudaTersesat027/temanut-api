<?php

namespace Tests\Feature\Api\V1\Ai;

use App\Jobs\ProcessAiReply;
use App\Models\AiProcessing;
use App\Models\User;
use App\Services\AiMention;
use App\Services\AiProvider;
use App\Services\NotificationService;
use App\Services\PostVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AiReplyTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $body): array
    {
        return ['body' => $body, 'kind' => 'question', 'category' => 'discussion', 'visibility' => 'public'];
    }

    public function test_valid_mention_creates_a_durable_queue_job_but_urls_and_non_mentions_do_not(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/posts', $this->payload('See https://example.test/@teman-ut'))
            ->assertCreated();
        $this->withToken($token)->postJson('/api/v1/posts', $this->payload('Hello @teman-ut-plus'))
            ->assertCreated();
        $this->withToken($token)->postJson('/api/v1/posts', $this->payload('See https://example.test/?q=@teman-ut'))
            ->assertCreated();
        $response = $this->withToken($token)->postJson('/api/v1/posts', $this->payload('Hai @Teman-UT, bantu ya'))
            ->assertCreated()->assertJsonPath('data.ai_reply.status', 'queued');
        $this->assertDatabaseCount('ai_processings', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->withToken($token)->getJson('/api/v1/posts/'.$response->json('data.post.id').'/ai-reply')
            ->assertOk()->assertJsonPath('data.ai_reply.status', 'queued');
    }

    public function test_retry_does_not_duplicate_the_ai_comment_and_completion_notifies_the_author(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/posts', $this->payload('@teman-ut help'))
            ->assertCreated();
        $processing = AiProcessing::firstOrFail();
        $provider = new class implements AiProvider
        {
            public function reply(string $text, string $idempotencyKey): array
            {
                return ['text' => 'Jawaban uji', 'model' => 'test-model', 'input_tokens' => 12, 'output_tokens' => 8];
            }
        };
        $job = new ProcessAiReply($processing->id);
        $job->handle($provider, app(NotificationService::class), app(PostVisibility::class), app(AiMention::class));
        $job->handle($provider, app(NotificationService::class), app(PostVisibility::class), app(AiMention::class));
        $this->assertDatabaseCount('comments', 1);
        $this->assertDatabaseHas('ai_processings', ['id' => $processing->id, 'status' => 'completed', 'input_tokens' => 12, 'prompt_version' => 'v1']);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $user->id, 'type' => 'ai_reply_completed']);
        $this->withToken($token)->getJson('/api/v1/posts/'.$processing->post->public_id.'/comments')
            ->assertOk()->assertJsonPath('data.0.author.account_type', 'ai')->assertJsonPath('data.0.source', 'ai_assistant');
        $aiUser = User::query()->where('username', 'teman-ut')->firstOrFail();
        $aiUser->forceFill(['password' => 'knownpassword123'])->save();
        $this->withToken($token)->putJson("/api/v1/users/{$aiUser->public_id}/follow")->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/users/teman-ut')->assertNotFound();
        $this->postJson('/api/v1/auth/login', ['login' => $aiUser->email, 'password' => 'knownpassword123'])->assertUnauthorized();
    }

    public function test_provider_failure_never_deletes_the_post_and_final_failure_is_private(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/posts', $this->payload('@teman-ut help'))->assertCreated();
        $processing = AiProcessing::firstOrFail();
        $provider = new class implements AiProvider
        {
            public function reply(string $text, string $idempotencyKey): array
            {
                throw new RuntimeException('private provider secret');
            }
        };
        $job = new ProcessAiReply($processing->id);
        try {
            $job->handle($provider, app(NotificationService::class), app(PostVisibility::class), app(AiMention::class));
            $this->fail('Provider failure must be retried.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('private provider secret', $exception->getMessage());
        }
        $job->failed(new RuntimeException('private provider secret'));
        $this->assertDatabaseHas('ai_processings', ['id' => $processing->id, 'status' => 'failed']);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $user->id, 'type' => 'ai_reply_failed']);
        $this->withToken($token)->getJson('/api/v1/posts/'.$processing->post->public_id.'/ai-reply')
            ->assertOk()->assertDontSee('private provider secret');
    }

    public function test_quota_exhaustion_keeps_the_post_and_records_a_failed_job(): void
    {
        config(['services.openai.user_daily_limit' => 0]);
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/posts', $this->payload('@teman-ut help'))
            ->assertCreated()->assertJsonPath('data.ai_reply.status', 'failed');
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $user->id, 'type' => 'ai_reply_failed']);
    }

    public function test_worker_does_not_send_edited_content_when_mention_was_removed(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $postId = $this->withToken($token)->postJson('/api/v1/posts', $this->payload('@teman-ut help'))
            ->assertCreated()->json('data.post.id');
        $this->withToken($token)->patchJson("/api/v1/posts/$postId", ['body' => 'Private edit with no mention'])->assertOk();
        $processing = AiProcessing::firstOrFail();
        $provider = new class implements AiProvider
        {
            public function reply(string $text, string $idempotencyKey): array
            {
                throw new RuntimeException('Provider must not be called.');
            }
        };
        (new ProcessAiReply($processing->id))->handle($provider, app(NotificationService::class), app(PostVisibility::class), app(AiMention::class));
        $this->assertDatabaseHas('ai_processings', ['id' => $processing->id, 'status' => 'failed']);
        $this->assertDatabaseCount('comments', 0);
    }
}
