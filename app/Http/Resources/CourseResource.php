<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $enrollment = $this->students->first()?->pivot;

        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->name,
            'progress_percent' => (int) $enrollment->progress_percent,
            'next_item' => $enrollment->next_item,
            'created_at' => $this->created_at?->utc()->toISOString(),
            'updated_at' => $this->updated_at?->utc()->toISOString(),
        ];
    }
}
