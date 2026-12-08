<?php

namespace Tests\Feature\Api\V1\Ai;

use App\Models\User;
use App\Services\OpenAiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class OpenAiProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_database_worker_processes_a_queued_job_using_mocked_openai_http(): void
    {
        config(['services.openai.key' => 'test-only-key']);
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/v1/moderations' => Http::sequence()
                ->push(['results' => [['flagged' => false]]])
                ->push(['results' => [['flagged' => false]]]),
            'api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'test-model',
                'choices' => [['message' => ['content' => 'Belajar secara bertahap.']]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 8],
            ]),
        ]);
        $user = User::factory()->create();
        $this->withToken($user->createToken('test')->plainTextToken)->postJson('/api/v1/posts', [
            'body' => '@teman-ut bagaimana belajar?', 'kind' => 'question', 'category' => 'discussion', 'visibility' => 'public',
        ])->assertCreated()->assertJsonPath('data.ai_reply.status', 'queued');
        $this->artisan('queue:work', ['connection' => 'temanut-ai', '--queue' => 'temanut-ai', '--once' => true, '--sleep' => 0])
            ->assertExitCode(0);
        $this->assertDatabaseHas('ai_processings', ['status' => 'completed', 'model' => 'test-model', 'input_tokens' => 10]);
        $this->assertDatabaseCount('comments', 1);
        Http::assertSentCount(3);
    }

    public function test_provider_refuses_flagged_input_without_sending_a_completion_request(): void
    {
        config(['services.openai.key' => 'test-only-key']);
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/v1/moderations' => Http::response(['results' => [['flagged' => true]]])]);
        $this->expectException(RuntimeException::class);
        try {
            app(OpenAiProvider::class)->reply('bad input', 'test-id');
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_provider_does_not_publish_flagged_output(): void
    {
        config(['services.openai.key' => 'test-only-key']);
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/v1/moderations' => Http::sequence()
                ->push(['results' => [['flagged' => false]]])
                ->push(['results' => [['flagged' => true]]]),
            'api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'test-model',
                'choices' => [['message' => ['content' => 'Flagged output']]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 8],
            ]),
        ]);
        $this->expectException(RuntimeException::class);
        try {
            app(OpenAiProvider::class)->reply('input', 'test-id');
        } finally {
            Http::assertSentCount(3);
        }
    }

    public function test_worker_retries_then_marks_failure_without_losing_the_post(): void
    {
        config(['services.openai.key' => null]);
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $this->withToken($user->createToken('test')->plainTextToken)->postJson('/api/v1/posts', [
            'body' => '@teman-ut help', 'kind' => 'question', 'category' => 'discussion', 'visibility' => 'public',
        ])->assertCreated();
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->artisan('queue:work', ['connection' => 'temanut-ai', '--queue' => 'temanut-ai', '--once' => true, '--sleep' => 0])
                ->assertExitCode(0);
            DB::table('jobs')->update(['available_at' => now()->timestamp - 1]);
        }
        $this->assertDatabaseHas('ai_processings', ['status' => 'failed', 'attempt' => 3]);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('comments', 0);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $user->id, 'type' => 'ai_reply_failed']);
        $this->assertDatabaseCount('failed_jobs', 1);
    }
}
