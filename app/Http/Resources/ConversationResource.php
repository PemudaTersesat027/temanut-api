<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $participants = $this->type === 'group'
            ? $this->group->memberships->pluck('user')
            : $this->participants->pluck('user');
        if ($this->lastMessage) {
            $this->lastMessage->setRelation('conversation', $this->resource);
        }

        return [
            'id' => $this->public_id,
            'type' => $this->type,
            'title' => $this->group?->name,
            'group_id' => $this->group?->public_id,
            'participants' => $participants->map(fn ($user) => [
                'id' => $user->public_id,
                'name' => $user->full_name,
                'avatar_url' => $user->avatar_url,
            ])->all(),
            'last_message' => $this->lastMessage ? (new MessageResource($this->lastMessage))->resolve($request) : null,
            'unread_count' => (int) $this->unread_count,
            'updated_at' => $this->updated_at?->utc()->toISOString(),
        ];
    }
}
