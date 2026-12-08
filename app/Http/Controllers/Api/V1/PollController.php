<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Poll;
use App\Services\PostQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PollController extends Controller
{
    public function vote(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();
        $input = $request->validate(['option_id' => ['required', 'string', 'max:30']]);
        DB::transaction(function () use ($post, $input, $request): void {
            $poll = Poll::query()->where('post_id', $post->id)->lockForUpdate()->first();
            if (! $poll || ($poll->closes_at && $poll->closes_at->isPast())) {
                throw ValidationException::withMessages(['option_id' => 'Poll tidak tersedia atau sudah ditutup.']);
            }
            $option = $poll->options()->where('public_id', $input['option_id'])->first();
            if (! $option) {
                throw ValidationException::withMessages(['option_id' => 'Opsi poll tidak valid.']);
            }
            DB::table('poll_votes')->upsert([[
                'poll_id' => $poll->id,
                'option_id' => $option->id,
                'user_id' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['poll_id', 'user_id'], ['option_id', 'updated_at']);
        });
        $post = $posts->visibleTo($request->user())->findOrFail($post->id);
        $data = (new PostResource($post))->resolve($request);

        return response()->json(['data' => ['poll' => $data['poll']], 'meta' => (object) []]);
    }
}
