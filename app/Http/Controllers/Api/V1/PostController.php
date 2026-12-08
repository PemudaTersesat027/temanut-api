<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePostRequest;
use App\Http\Requests\Api\V1\UpdatePostRequest;
use App\Http\Resources\AiProcessingResource;
use App\Http\Resources\PostResource;
use App\Services\PostCreator;
use App\Services\PostQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    public function store(StorePostRequest $request, PostQuery $posts, PostCreator $creator): JsonResponse
    {
        $post = $creator->create($request->user(), $request->validated());
        $post = $posts->visibleTo($request->user())->findOrFail($post->id);

        $data = ['post' => new PostResource($post)];
        if ($post->aiProcessing) {
            $post->aiProcessing->setRelation('post', $post);
            $data['ai_reply'] = new AiProcessingResource($post->aiProcessing);
        }

        return response()->json(['data' => $data, 'meta' => (object) []], 201);
    }

    public function show(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();

        return response()->json(['data' => ['post' => new PostResource($post)], 'meta' => (object) []]);
    }

    public function update(UpdatePostRequest $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();
        Gate::authorize('update', $post);
        if ($post->group_id && $request->has('visibility')) {
            throw ValidationException::withMessages(['visibility' => 'Visibilitas post grup tidak dapat diubah.']);
        }
        $post->update($request->validated());
        $post = $posts->visibleTo($request->user())->findOrFail($post->id);

        return response()->json(['data' => ['post' => new PostResource($post)], 'meta' => (object) []]);
    }

    public function destroy(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();
        Gate::authorize('delete', $post);
        $post->delete();

        return response()->json(['data' => ['deleted' => true], 'meta' => (object) []]);
    }
}
