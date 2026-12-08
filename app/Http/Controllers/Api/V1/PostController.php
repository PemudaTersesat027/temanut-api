<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePostRequest;
use App\Http\Requests\Api\V1\UpdatePostRequest;
use App\Http\Resources\AiProcessingResource;
use App\Http\Resources\PostResource;
use App\Models\User;
use App\Services\PostCreator;
use App\Services\PostQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    /**
     * Mengambil jumlah item per halaman.
     * Minimal 1 dan maksimal 50.
     */
    private function getPerPage(Request $request): int
    {
        return min(
            max($request->integer('limit', 20), 1),
            50
        );
    }

    /**
     * Membuat postingan baru.
     */
    public function store(
        StorePostRequest $request,
        PostQuery $posts,
        PostCreator $creator
    ): JsonResponse {
        $post = $creator->create(
            $request->user(),
            $request->validated()
        );

        $post = $posts
            ->visibleTo($request->user())
            ->findOrFail($post->id);

        $data = [
            'post' => new PostResource($post),
        ];

        if ($post->aiProcessing) {
            $post->aiProcessing->setRelation('post', $post);

            $data['ai_reply'] = new AiProcessingResource(
                $post->aiProcessing
            );
        }

        return response()->json([
            'data' => $data,
            'meta' => (object) [],
        ], 201);
    }

    /**
     * Menampilkan detail postingan.
     */
    public function show(
        Request $request,
        string $postId,
        PostQuery $posts
    ): JsonResponse {
        $post = $posts
            ->visibleTo($request->user())
            ->where('posts.public_id', $postId)
            ->firstOrFail();

        return response()->json([
            'data' => [
                'post' => new PostResource($post),
            ],
            'meta' => (object) [],
        ]);
    }

    /**
     * Memperbarui postingan.
     */
    public function update(
        UpdatePostRequest $request,
        string $postId,
        PostQuery $posts
    ): JsonResponse {
        $post = $posts
            ->visibleTo($request->user())
            ->where('posts.public_id', $postId)
            ->firstOrFail();

        Gate::authorize('update', $post);

        if ($post->group_id && $request->has('visibility')) {
            throw ValidationException::withMessages([
                'visibility' => 'Visibilitas post grup tidak dapat diubah.',
            ]);
        }

        $post->update($request->validated());

        $post = $posts
            ->visibleTo($request->user())
            ->findOrFail($post->id);

        return response()->json([
            'data' => [
                'post' => new PostResource($post),
            ],
            'meta' => (object) [],
        ]);
    }

    /**
     * Menghapus postingan.
     */
    public function destroy(
        Request $request,
        string $postId,
        PostQuery $posts
    ): JsonResponse {
        $post = $posts
            ->visibleTo($request->user())
            ->where('posts.public_id', $postId)
            ->firstOrFail();

        Gate::authorize('delete', $post);

        $post->delete();

        return response()->json([
            'data' => [
                'deleted' => true,
            ],
            'meta' => (object) [],
        ]);
    }

    /**
     * Mengambil postingan milik pengguna yang sedang login.
     */
    public function myPosts(
        Request $request,
        PostQuery $posts
    ): JsonResponse {
        $paginator = $posts
            ->visibleTo($request->user())
            ->where('posts.author_id', $request->user()->id)
            ->orderByDesc('posts.created_at')
            ->orderByDesc('posts.id')
            ->cursorPaginate($this->getPerPage($request));

        return response()->json([
            'data' => PostResource::collection($paginator->items()),
            'meta' => [
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /**
     * Mengambil postingan milik pengguna berdasarkan username.
     */
    public function userPosts(
        Request $request,
        string $username,
        PostQuery $posts
    ): JsonResponse {
        $user = User::where('username', $username)->firstOrFail();

        $paginator = $posts
            ->visibleTo($request->user())
            ->where('posts.author_id', $user->id)
            ->orderByDesc('posts.created_at')
            ->orderByDesc('posts.id')
            ->cursorPaginate($this->getPerPage($request));

        return response()->json([
            'data' => PostResource::collection($paginator->items()),
            'meta' => [
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }
}
