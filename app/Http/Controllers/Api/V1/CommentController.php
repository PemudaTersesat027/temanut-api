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
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CommentController extends Controller
{
    public function index(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $post = $this->findPost($request, $postId, $posts);
        $scope = 'comments:'.$post->public_id.':'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = $this->query($request)->where('comments.post_id', $post->id)
            ->orderBy('created_at')->orderBy('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => CommentResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, string $postId, PostQuery $posts, NotificationService $notifications, PostVisibility $visibility): JsonResponse
    {
        $post = $this->findPost($request, $postId, $posts);
        $input = $request->validate([
            'body' => ['required', 'string', 'max:2000', 'regex:/\S/u'],
            'parent_id' => ['nullable', 'string', 'max:30'],
        ]);
        $parent = isset($input['parent_id'])
            ? Comment::query()->where('post_id', $post->id)->where('public_id', $input['parent_id'])->first()
            : null;
        if (isset($input['parent_id']) && ! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'Komentar induk tidak ditemukan pada post ini.']);
        }

        $comment = DB::transaction(function () use ($post, $request, $input, $parent, $notifications, $visibility): Comment {
            $comment = new Comment(['body' => $input['body']]);
            $comment->post()->associate($post);
            $comment->author()->associate($request->user());
            if ($parent) {
                $comment->parent()->associate($parent);
            }
            $comment->save();
            $parentAuthor = $parent?->author;
            if ($parentAuthor && $visibility->apply(Post::query(), $parentAuthor)->whereKey($post->id)->exists()) {
                $notifications->create($parentAuthor, $request->user(), 'comment_replied', 'post', $post->public_id, 'Komentar mendapat balasan');
            }
            if ((! $parentAuthor || ! $parentAuthor->is($post->author))
                && $visibility->apply(Post::query(), $post->author)->whereKey($post->id)->exists()) {
                $notifications->create($post->author, $request->user(), 'comment_added', 'post', $post->public_id, 'Komentar baru');
            }

            return $comment;
        });
        $comment = $this->query($request)->findOrFail($comment->id);

        return response()->json(['data' => ['comment' => new CommentResource($comment)], 'meta' => (object) []], 201);
    }

    public function update(Request $request, string $commentId, PostQuery $posts): JsonResponse
    {
        $comment = $this->findComment($request, $commentId, $posts);
        Gate::authorize('update', $comment);
        $input = $request->validate(['body' => ['required', 'string', 'max:2000', 'regex:/\S/u']]);
        $comment->update($input);
        $comment = $this->query($request)->findOrFail($comment->id);

        return response()->json(['data' => ['comment' => new CommentResource($comment)], 'meta' => (object) []]);
    }

    public function destroy(Request $request, string $commentId, PostQuery $posts): JsonResponse
    {
        $comment = $this->findComment($request, $commentId, $posts);
        Gate::authorize('delete', $comment);
        DB::transaction(function () use ($comment): void {
            if ($comment->discussion_id) {
                $comment->discussion()->where('best_answer_id', $comment->id)->update(['best_answer_id' => null]);
            }
            $comment->delete();
        });

        return response()->json(['data' => ['deleted' => true], 'meta' => (object) []]);
    }

    public function like(Request $request, string $commentId, PostQuery $posts): JsonResponse
    {
        $comment = $this->findComment($request, $commentId, $posts);
        DB::table('comment_likes')->upsert([[
            'comment_id' => $comment->id,
            'user_id' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['comment_id', 'user_id'], ['updated_at']);

        return $this->likeResponse($comment, true);
    }

    public function unlike(Request $request, string $commentId, PostQuery $posts): JsonResponse
    {
        $comment = $this->findComment($request, $commentId, $posts);
        DB::table('comment_likes')->where('comment_id', $comment->id)->where('user_id', $request->user()->id)->delete();

        return $this->likeResponse($comment, false);
    }

    private function query(Request $request): Builder
    {
        return Comment::query()->with(['author', 'post', 'parent', 'discussion'])->withCount('likes')
            ->withExists(['likes as viewer_has_liked' => fn (Builder $query) => $query->where('users.id', $request->user()->id)]);
    }

    private function findPost(Request $request, string $postId, PostQuery $posts): Post
    {
        return $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();
    }

    private function findComment(Request $request, string $commentId, PostQuery $posts): Comment
    {
        $comment = Comment::query()->where('public_id', $commentId)->firstOrFail();
        $posts->visibleTo($request->user())->where('posts.id', $comment->post_id)->firstOrFail();

        return $comment;
    }

    private function likeResponse(Comment $comment, bool $liked): JsonResponse
    {
        return response()->json([
            'data' => ['viewer_has_liked' => $liked, 'likes_count' => $comment->likes()->count()],
            'meta' => (object) [],
        ]);
    }
}
