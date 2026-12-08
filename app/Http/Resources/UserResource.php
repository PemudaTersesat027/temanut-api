<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $full_name
 * @property string $username
 * @property string $email
 * @property Carbon|null $created_at
 */
class UserResource extends JsonResource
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
            'name' => $this->full_name,
            'full_name' => $this->full_name,
            'username' => $this->username,
            'email' => $this->when(
                $request->routeIs('auth.register', 'auth.login') || $request->user()?->is($this->resource),
                $this->email,
            ),
            'avatar_url' => $this->avatar_url,
            'cover_url' => $this->cover_url,
            'bio' => $this->bio,
            'study_program' => $this->study_program,
            'cohort' => $this->cohort,
            'location' => $this->location,
            'account_type' => $this->account_type,
            'followers_count' => $this->when(isset($this->resource->followers_count), $this->resource->followers_count),
            'following_count' => $this->when(isset($this->resource->following_count), $this->resource->following_count),
            'posts_count' => $this->when(isset($this->resource->posts_count), $this->resource->posts_count),
            'viewer_is_following' => $this->when(isset($this->resource->viewer_is_following), (bool) $this->resource->viewer_is_following),
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }
}
