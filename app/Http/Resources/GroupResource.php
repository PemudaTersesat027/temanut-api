<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GroupResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $membership = $this->memberships->first();

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'privacy' => $this->privacy,
            'cover_url' => $this->cover ? route('uploads.file', ['attachmentId' => $this->cover->public_id]) : $this->cover_url,
            'avatar_url' => $this->avatar ? route('uploads.file', ['attachmentId' => $this->avatar->public_id]) : $this->avatar_url,
            'members_count' => (int) $this->members_count,
            'viewer_is_member' => $membership !== null,
            'viewer_role' => $membership?->role,
            'created_by' => ['id' => $this->creator->public_id, 'name' => $this->creator->full_name],
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }
}
