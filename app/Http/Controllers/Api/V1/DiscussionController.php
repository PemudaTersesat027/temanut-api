<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DiscussionResource;
use App\Models\Comment;
use App\Models\Discussion;
use App\Models\Post;
use App\Services\PostCreator;
use App\Services\PostQuery;
use App\Support\ScopedCursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiscussionController extends Controller
{
    public function index(Request $request, PostQuery $posts): JsonResponse
    {
        $input = $request->validate([
            'sort' => ['sometimes', Rule::in(['latest', 'popular', 'unanswered'])],
            'category' => ['sometimes', Rule::in(['general', 'discussion', 'achievement', 'material', 'information', 'community_news'])],
            'q' => ['sometimes', 'string', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $sort = $input['sort'] ?? 'latest';
        $scope = json_encode(['discussions', $request->user()->public_id, $sort, $input['category'] ?? null, $input['q'] ?? null], JSON_THROW_ON_ERROR);
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $query = $posts->visibleTo($request->user())->whereHas('discussion');
        if ($sort === 'unanswered') {
            $query->whereDoesntHave('answers');
        }
        if (isset($input['category'])) {
            $query->where('category', $input['category']);
        }
        if (isset($input['q'])) {
            $term = '%'.$input['q'].'%';
            $query->where(fn (Builder $query) => $query->where('posts.body', 'like', $term)
                ->orWhereHas('discussion', fn (Builder $discussion) => $discussion->where('title', 'like', $term)));
        }
        if ($sort === 'popular') {
            $query->withCount('answers')->orderByDesc('answers_count');
        } else {
            $query->orderByDesc('created_at');
        }
        $page = $query->orderByDesc('id')->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => DiscussionResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, PostCreator $creator, PostQuery $posts): JsonResponse
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200', 'regex:/\S/u'],
            'body' => ['required', 'string', 'max:500', 'regex:/\S/u'],
            'category' => ['required', Rule::in(['general', 'discussion', 'achievement', 'material', 'information', 'community_news'])],
            'visibility' => ['required', Rule::in(['public', 'group'])],
            'group_id' => ['required_if:visibility,group', 'prohibited_unless:visibility,group', 'nullable', 'string', 'max:30'],
        ]);
        $post = DB::transaction(function () use ($request, $input, $creator) {
            $post = $creator->create($request->user(), $input + ['kind' => 'question']);
            $post->discussion()->create(['title' => $input['title']]);

            return $post;
        });
        $post = $posts->visibleTo($request->user())->findOrFail($post->id);

        return response()->json(['data' => ['discussion' => new DiscussionResource($post)], 'meta' => (object) []], 201);
    }

    public function show(Request $request, string $discussionId, PostQuery $posts, DiscussionAnswerController $answers): JsonResponse
    {
        $post = $this->findPost($request, $discussionId, $posts);
        [$items, $meta] = $answers->page($request, $post);

        return response()->json(['data' => ['discussion' => new DiscussionResource($post), 'answers' => $items], 'meta' => $meta]);
    }

    public function bestAnswer(Request $request, string $discussionId, PostQuery $posts): JsonResponse
    {
        $post = $this->findPost($request, $discussionId, $posts);
        if ($post->author_id !== $request->user()->id) {
            abort(403);
        }
        $input = $request->validate(['answer_id' => ['required', 'string', 'max:30']]);
        DB::transaction(function () use ($post, $input): void {
            $discussion = Discussion::query()->where('id', $post->discussion->id)->lockForUpdate()->firstOrFail();
            $answer = Comment::query()->where('discussion_id', $discussion->id)
                ->whereNull('parent_id')->where('public_id', $input['answer_id'])->first();
            if (! $answer) {
                throw ValidationException::withMessages(['answer_id' => 'Jawaban tidak tersedia pada diskusi ini.']);
            }
            $discussion->bestAnswer()->associate($answer);
            $discussion->save();
        });
        $post = $posts->visibleTo($request->user())->findOrFail($post->id);

        return response()->json(['data' => ['discussion' => new DiscussionResource($post)], 'meta' => (object) []]);
    }

    public function findPost(Request $request, string $discussionId, PostQuery $posts): Post
    {
        return $posts->visibleTo($request->user())
            ->whereHas('discussion', fn (Builder $query) => $query->where('public_id', $discussionId))
            ->firstOrFail();
    }
}
