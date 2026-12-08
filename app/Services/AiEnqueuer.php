<?php

namespace App\Services;

use App\Jobs\ProcessAiReply;
use App\Models\AiProcessing;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class AiEnqueuer
{
    public function __construct(private AiMention $mention, private NotificationService $notifications) {}

    public function enqueue(Post $post, User $user): ?AiProcessing
    {
        if (! $this->mention->matches($post->body)) {
            return null;
        }
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $day = now()->utc()->toDateString();
        DB::table('ai_quota_windows')->insertOrIgnore(['day' => $day, 'used' => 0]);
        $global = DB::table('ai_quota_windows')->where('day', $day)->lockForUpdate()->first();
        $userCount = AiProcessing::query()->where('user_id', $user->id)->where('counts_toward_quota', true)
            ->where('created_at', '>=', now()->utc()->startOfDay())
            ->where('created_at', '<', now()->utc()->startOfDay()->addDay())->count();
        $allowed = $userCount < max(0, (int) config('services.openai.user_daily_limit'))
            && $global->used < max(0, (int) config('services.openai.global_daily_limit'));
        $processing = new AiProcessing([
            'status' => $allowed ? 'queued' : 'failed',
            'failure_reason' => $allowed ? null : 'quota_exceeded',
            'counts_toward_quota' => $allowed,
        ]);
        $processing->post()->associate($post);
        $processing->user()->associate($user);
        $processing->save();
        if ($allowed) {
            DB::table('ai_quota_windows')->where('day', $day)->increment('used');
            $job = (new ProcessAiReply($processing->id))->onConnection('temanut-ai')->onQueue('temanut-ai');
            Queue::connection('temanut-ai')->pushOn('temanut-ai', $job);
        } else {
            $this->notifications->create($user, null, 'ai_reply_failed', 'post', $post->public_id, 'Balasan AI tidak tersedia');
        }

        return $processing;
    }
}
