<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use App\Services\NotificationService;
use App\Services\PostQuery;
use App\Services\PostVisibility;
use App\Support\ScopedCursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiscussionAnswerController extends Controller
{
    public function index(Request $request, string $discussionId, PostQuery $posts, DiscussionController $discussions): JsonResponse
    {
        $post = $discussions->findPost($request, $discussionId, $posts);
        [$items, $meta] = $this->page($request, $post);

        return response()->json(['data' => $items, 'meta' => $meta]);
    }

    public function store(Request $request, string $discussionId, PostQuery $posts, DiscussionController $discussions, NotificationService $notifications, PostVisibility $visibility): JsonResponse
    {
        $post = $discussions->findPost($request, $discussionId, $posts);
        $input = $request->validate([
            'body' => ['required', 'string', 'max:2000', 'regex:/\S/u'],
            'parent_id' => ['nullable', 'string', 'max:30'],
        ]);
        $parent = isset($input['parent_id'])
            ? Comment::query()->where('discussion_id', $post->discussion->id)->where('public_id', $input['parent_id'])->first()
            : null;
        if (isset($input['parent_id']) && ! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'Jawaban induk tidak tersedia pada diskusi ini.']);
        }
        $answer = DB::transaction(function () use ($input, $post, $request, $parent, $notifications, $visibility): Comment {
            $answer = new Comment(['body' => $input['body']]);
            $answer->post()->associate($post);
            $answer->discussion()->associate($post->discussion);
            $answer->author()->associate($request->user());
            if ($parent) {
                $answer->parent()->associate($parent);
            }
            $answer->save();
            if ($visibility->apply(Post::query(), $post->author)->whereKey($post->id)->exists()) {
                $notifications->create($post->author, $request->user(), 'discussion_answered', 'post', $post->public_id, 'Jawaban diskusi baru');
            }

            return $answer;
        });
        $answer = $this->query($request)->findOrFail($answer->id);

        return response()->json(['data' => ['answer' => new CommentResource($answer)], 'meta' => (object) []], 201);
    }

    /**
     * @return array{0: array, 1: array{next_cursor: ?string, has_more: bool}}
     */
    public function page(Request $request, Post $post): array
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $scope = 'answers:'.$post->discussion->public_id.':'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = $this->query($request)->where('discussion_id', $post->discussion->id)
            ->orderBy('created_at')->orderBy('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return [
            CommentResource::collection($page->items())->resolve($request),
            ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ];
    }

    private function query(Request $request): Builder
    {
        return Comment::query()->with(['author', 'post', 'parent', 'discussion'])->withCount('likes')
            ->withExists(['likes as viewer_has_liked' => fn (Builder $query) => $query->where('users.id', $request->user()->id)]);
    }
}
