<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Report;
use App\Models\User;
use App\Services\GroupQuery;
use App\Services\PostQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function store(Request $request, PostQuery $posts, GroupQuery $groups): JsonResponse
    {
        $input = $request->validate([
            'target_type' => ['required', Rule::in(['post', 'comment', 'user', 'group'])],
            'target_id' => ['required', 'string', 'max:30'],
            'reason' => ['required', 'string', 'max:100', 'regex:/\S/u'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        match ($input['target_type']) {
            'post' => $posts->visibleTo($request->user())->where('posts.public_id', $input['target_id'])->firstOrFail(),
            'group' => $groups->visibleTo($request->user())->where('groups.public_id', $input['target_id'])->firstOrFail(),
            'user' => User::query()->whereIn('account_type', ['student', 'developer', 'official'])->where('public_id', $input['target_id'])->firstOrFail(),
            'comment' => $this->visibleComment($request, $input['target_id'], $posts),
        };
        $report = Report::query()->firstOrCreate([
            'reporter_id' => $request->user()->id,
            'target_type' => $input['target_type'],
            'target_id' => $input['target_id'],
        ], ['reason' => $input['reason'], 'details' => $input['details'] ?? null]);
        if (! $report->wasRecentlyCreated) {
            abort(409, 'Laporan sudah dikirim.');
        }

        return response()->json(['data' => ['report' => ['id' => $report->public_id]], 'meta' => (object) []], 201);
    }

    private function visibleComment(Request $request, string $id, PostQuery $posts): Comment
    {
        $comment = Comment::query()->where('public_id', $id)->firstOrFail();
        $posts->visibleTo($request->user())->where('posts.id', $comment->post_id)->firstOrFail();

        return $comment;
    }
}
