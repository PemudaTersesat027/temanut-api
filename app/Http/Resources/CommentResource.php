<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'post_id' => $this->post->public_id,
            'discussion_id' => $this->discussion?->public_id,
            'author' => [
                'id' => $this->author->public_id,
                'name' => $this->author->full_name,
                'username' => $this->author->username,
                'avatar_url' => $this->author->avatar_url,
                'account_type' => $this->author->account_type,
            ],
            'body' => $this->body,
            'parent_id' => $this->parent?->public_id,
            'is_best_answer' => $this->discussion !== null && $this->discussion->best_answer_id === $this->id,
            'likes_count' => (int) $this->likes_count,
            'viewer_has_liked' => (bool) $this->viewer_has_liked,
            'created_at' => $this->created_at?->utc()->toISOString(),
            'source' => $this->when($this->author->account_type === 'ai', 'ai_assistant'),
        ];
    }
}
