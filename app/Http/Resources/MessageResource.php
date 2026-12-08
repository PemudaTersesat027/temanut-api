<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $conversation = $this->conversation;
        $recipientIds = $conversation->type === 'group'
            ? $conversation->group->memberships->pluck('user_id')->filter(fn ($id) => $id !== $this->sender_id)
            : $conversation->participants->pluck('user_id')->filter(fn ($id) => $id !== $this->sender_id);
        $readBy = $conversation->participants->filter(
            fn ($participant) => ($participant->last_read_message_id ?? 0) >= $this->id,
        )->pluck('user_id')->all();
        $read = $recipientIds->isNotEmpty() && $recipientIds->every(fn ($id) => in_array($id, $readBy, true));

        return [
            'id' => $this->public_id,
            'conversation_id' => $this->conversation->public_id,
            'sender' => [
                'id' => $this->sender->public_id,
                'name' => $this->sender->full_name,
                'avatar_url' => $this->sender->avatar_url,
            ],
            'body' => $this->body,
            'attachments' => AttachmentResource::collection($this->attachments)->resolve($request),
            'created_at' => $this->created_at?->utc()->toISOString(),
            'status' => $read ? 'read' : 'sent',
        ];
    }
}
