<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiscussionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->discussion->public_id,
            'title' => $this->discussion->title,
            'post' => (new PostResource($this->resource))->resolve($request),
            'answers_count' => (int) $this->discussion->answers_count,
            'best_answer_id' => $this->discussion->bestAnswer?->public_id,
            'viewer_can_mark_best' => $this->author_id === $request->user()->id,
        ];
    }
}
