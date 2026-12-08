<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\NotificationService;
use App\Services\PostQuery;
use App\Services\PostVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PostInteractionController extends Controller
{
    public function like(Request $request, string $postId, PostQuery $posts, NotificationService $notifications, PostVisibility $visibility): JsonResponse
    {
        $post = $this->findVisiblePost($request, $postId, $posts);
        DB::transaction(function () use ($post, $request, $notifications, $visibility): void {
            $inserted = DB::table('post_likes')->insertOrIgnore([
                'post_id' => $post->id,
                'user_id' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($inserted && $visibility->apply(Post::query(), $post->author)->whereKey($post->id)->exists()) {
                $notifications->create($post->author, $request->user(), 'post_liked', 'post', $post->public_id, 'Post disukai');
            }
        });

        return $this->likeResponse($post, true);
    }

    public function unlike(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $this->findVisiblePost($request, $postId, $posts);
        $this->remove('post_likes', $post, $request);

        return $this->likeResponse($post, false);
    }

    public function bookmark(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $this->findVisiblePost($request, $postId, $posts);
        $this->add('post_bookmarks', $post, $request);

        return response()->json(['data' => ['viewer_has_saved' => true], 'meta' => (object) []]);
    }

    public function unbookmark(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $this->findVisiblePost($request, $postId, $posts);
        $this->remove('post_bookmarks', $post, $request);

        return response()->json(['data' => ['viewer_has_saved' => false], 'meta' => (object) []]);
    }

    public function share(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $this->findVisiblePost($request, $postId, $posts);
        $request->validate(['target' => ['required', Rule::in(['copy_link'])]]);
        Post::query()->whereKey($post->id)->increment('shares_count');
        $post->refresh();

        return response()->json([
            'data' => [
                'share_url' => rtrim((string) config('app.url'), '/').'/api/v1/posts/'.$post->public_id,
                'shares_count' => (int) $post->shares_count,
            ],
            'meta' => (object) [],
        ]);
    }

    private function findVisiblePost(Request $request, string $postId, PostQuery $posts): Post
    {
        return $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();
    }

    private function add(string $table, Post $post, Request $request): void
    {
        DB::table($table)->upsert([[
            'post_id' => $post->id,
            'user_id' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['post_id', 'user_id'], ['updated_at']);
    }

    private function remove(string $table, Post $post, Request $request): void
    {
        DB::table($table)->where('post_id', $post->id)->where('user_id', $request->user()->id)->delete();
    }

    private function likeResponse(Post $post, bool $liked): JsonResponse
    {
        return response()->json([
            'data' => ['viewer_has_liked' => $liked, 'likes_count' => $post->likes()->count()],
            'meta' => (object) [],
        ]);
    }
}
