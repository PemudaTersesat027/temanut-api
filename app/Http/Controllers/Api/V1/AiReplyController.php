<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AiProcessingResource;
use App\Services\PostQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiReplyController extends Controller
{
    public function show(Request $request, string $postId, PostQuery $posts): JsonResponse
    {
        $post = $posts->visibleTo($request->user())->where('posts.public_id', $postId)->firstOrFail();
        if (! $post->aiProcessing) {
            abort(404);
        }
        $post->aiProcessing->setRelation('post', $post);

        return response()->json(['data' => ['ai_reply' => new AiProcessingResource($post->aiProcessing)], 'meta' => (object) []]);
    }
}
