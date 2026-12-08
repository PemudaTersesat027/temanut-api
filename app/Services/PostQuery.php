<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PostQuery
{
    public function __construct(private PostVisibility $visibility) {}

    public function visibleTo(User $viewer): Builder
    {
        return $this->visibility->apply(Post::query(), $viewer)
            ->with([
                'author',
                'group',
                'attachments.uploader',
                'aiProcessing.comment',
                'discussion' => fn ($query) => $query->withCount('answers')->with('bestAnswer'),
                'poll.options' => fn ($query) => $query->withCount('votes'),
                'poll.votes' => fn ($query) => $query->where('user_id', $viewer->id),
            ])
            ->withCount(['likes', 'comments'])
            ->withExists([
                'likes as viewer_has_liked' => fn (Builder $query) => $query->where('users.id', $viewer->id),
                'bookmarks as viewer_has_saved' => fn (Builder $query) => $query->where('users.id', $viewer->id),
            ]);
    }
}
