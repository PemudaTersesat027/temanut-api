<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->aiProcessing) {
            $this->aiProcessing->setRelation('post', $this->resource);
        }

        return [
            'id' => $this->public_id,
            'author' => [
                'id' => $this->author->public_id,
                'name' => $this->author->full_name,
                'username' => $this->author->username,
                'avatar_url' => $this->author->avatar_url,
                'account_type' => $this->author->account_type,
            ],
            'body' => $this->body,
            'kind' => $this->kind,
            'category' => $this->category,
            'visibility' => $this->visibility,
            'group_id' => $this->group?->public_id,
            'attachments' => AttachmentResource::collection($this->attachments)->resolve($request),
            'poll' => $this->poll ? [
                'question' => $this->poll->question,
                'options' => $this->poll->options->map(fn ($option) => [
                    'id' => $option->public_id,
                    'label' => $option->label,
                    'votes_count' => (int) $option->votes_count,
                ])->all(),
                'total_votes' => (int) $this->poll->options->sum('votes_count'),
                'viewer_vote_id' => $this->poll->options->firstWhere('id', $this->poll->votes->first()?->option_id)?->public_id,
                'closes_at' => $this->poll->closes_at?->utc()->toISOString(),
            ] : null,
            'ai_reply' => $this->aiProcessing ? (new AiProcessingResource($this->aiProcessing))->resolve($request) : null,
            'likes_count' => (int) $this->likes_count,
            'comments_count' => (int) $this->comments_count,
            'shares_count' => (int) $this->shares_count,
            'viewer_has_liked' => (bool) $this->viewer_has_liked,
            'viewer_has_saved' => (bool) $this->viewer_has_saved,
            'created_at' => $this->created_at?->utc()->toISOString(),
            'updated_at' => $this->updated_at?->utc()->toISOString(),
        ];
    }
}
