<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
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
            'type' => $this->type,
            'actor' => $this->actor ? [
                'id' => $this->actor->public_id,
                'name' => $this->actor->full_name,
                'avatar_url' => $this->actor->avatar_url,
            ] : null,
            'subject' => ['type' => $this->subject_type, 'id' => $this->subject_id, 'label' => $this->subject_label],
            'read_at' => $this->read_at?->utc()->toISOString(),
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }
}
