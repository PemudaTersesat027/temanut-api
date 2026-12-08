<?php

namespace App\Jobs;

use App\Models\AiProcessing;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\AiMention;
use App\Services\AiProvider;
use App\Services\NotificationService;
use App\Services\PostVisibility;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProcessAiReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 65;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(public int $processingId) {}

    /**
     * Execute the job.
     */
    public function handle(AiProvider $provider, NotificationService $notifications, PostVisibility $visibility, AiMention $mention): void
    {
        $lock = Cache::lock('ai-processing:'.$this->processingId, 75);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }
        try {
            $processing = DB::transaction(function (): ?AiProcessing {
                $processing = AiProcessing::query()->whereKey($this->processingId)->lockForUpdate()->first();
                if (! $processing || in_array($processing->status, ['completed', 'failed'], true)) {
                    return null;
                }
                $processing->forceFill([
                    'status' => 'processing',
                    'attempt' => $processing->attempt + 1,
                    'provider' => 'openai',
                    'model' => config('services.openai.model'),
                    'prompt_version' => config('services.openai.prompt_version'),
                ])->save();

                return $processing;
            });
            if (! $processing) {
                return;
            }
            $post = $visibility->apply(Post::query(), $processing->user)->whereKey($processing->post_id)->first();
            if (! $post || ! $mention->matches($post->body)) {
                $this->failed(null);

                return;
            }
            $bodyHash = hash('sha256', $post->body);
            $started = hrtime(true);
            $result = $provider->reply($post->body, $processing->public_id);
            $elapsed = (int) ((hrtime(true) - $started) / 1_000_000);

            DB::transaction(function () use ($processing, $result, $elapsed, $notifications, $visibility, $bodyHash): void {
                $current = AiProcessing::query()->whereKey($processing->id)->lockForUpdate()->firstOrFail();
                if (in_array($current->status, ['completed', 'failed'], true)) {
                    return;
                }
                $post = $visibility->apply(Post::query(), $current->user)->whereKey($current->post_id)->first();
                if (! $post || ! hash_equals($bodyHash, hash('sha256', $post->body))) {
                    $current->forceFill(['status' => 'failed', 'failure_reason' => 'unavailable'])->save();
                    $hiddenPost = Post::withTrashed()->find($current->post_id);
                    if ($hiddenPost) {
                        $notifications->create($current->user, null, 'ai_reply_failed', 'post', $hiddenPost->public_id, 'Balasan AI tidak tersedia');
                    }

                    return;
                }
                $aiUser = User::unguarded(fn () => User::query()->firstOrCreate(
                    ['username' => 'teman-ut'],
                    [
                        'full_name' => 'TemanUT AI',
                        'email' => 'temanut-ai@system.invalid',
                        'password' => Str::random(48),
                        'account_type' => 'ai',
                    ],
                ));
                if ($aiUser->account_type !== 'ai' || $aiUser->email !== 'temanut-ai@system.invalid') {
                    throw new RuntimeException('AI identity unavailable.');
                }
                $comment = new Comment(['body' => $result['text']]);
                $comment->post()->associate($post);
                $comment->author()->associate($aiUser);
                $comment->save();
                $inputRate = config('services.openai.input_cost_per_million');
                $outputRate = config('services.openai.output_cost_per_million');
                $cost = is_numeric($inputRate) && is_numeric($outputRate)
                    ? ($result['input_tokens'] * (float) $inputRate + $result['output_tokens'] * (float) $outputRate) / 1_000_000
                    : null;
                $current->comment()->associate($comment);
                $current->forceFill([
                    'status' => 'completed',
                    'provider' => 'openai',
                    'model' => $result['model'],
                    'input_tokens' => $result['input_tokens'],
                    'output_tokens' => $result['output_tokens'],
                    'latency_ms' => $elapsed,
                    'estimated_cost' => $cost,
                ])->save();
                $notifications->create($current->user, $aiUser, 'ai_reply_completed', 'post', $post->public_id, 'Balasan AI tersedia');
            });
        } catch (Throwable $exception) {
            throw new RuntimeException('AI processing failed.');
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function (): void {
            $processing = AiProcessing::query()->whereKey($this->processingId)->lockForUpdate()->first();
            if (! $processing || in_array($processing->status, ['completed', 'failed'], true)) {
                return;
            }
            $processing->forceFill(['status' => 'failed', 'failure_reason' => 'unavailable'])->save();
            $post = Post::withTrashed()->find($processing->post_id);
            if ($post) {
                app(NotificationService::class)->create($processing->user, null, 'ai_reply_failed', 'post', $post->public_id, 'Balasan AI tidak tersedia');
            }
        });
    }
}
