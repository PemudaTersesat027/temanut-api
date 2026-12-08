<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgendaResource extends JsonResource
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
            'title' => $this->title,
            'type' => $this->type,
            'starts_at' => $this->starts_at?->utc()->toISOString(),
            'ends_at' => $this->ends_at?->utc()->toISOString(),
            'notes' => $this->notes,
            'course_id' => $this->course?->public_id,
            'created_by' => $this->owner->public_id,
            'created_at' => $this->created_at?->utc()->toISOString(),
            'updated_at' => $this->updated_at?->utc()->toISOString(),
        ];
    }
}
