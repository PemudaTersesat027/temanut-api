<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttachmentResource extends JsonResource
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
            'name' => $this->name,
            'mime_type' => $this->mime_type,
            'size_bytes' => (int) $this->size_bytes,
            'url' => route('uploads.file', ['attachmentId' => $this->public_id]),
            'thumbnail_url' => null,
            'uploaded_by' => $this->uploader->public_id,
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }
}
