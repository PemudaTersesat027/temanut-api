<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PostVisibility
{
    public function apply(Builder $query, User $viewer): Builder
    {
        return $query->where('posts.moderation_state', 'visible')
            ->where(function (Builder $query) use ($viewer): void {
                $query->where(function (Builder $query) use ($viewer): void {
                    $query->whereIn('posts.visibility', ['public', 'followers'])
                        ->where(function (Builder $query) use ($viewer): void {
                            $query->where('posts.visibility', 'public')
                                ->orWhere('posts.author_id', $viewer->id)
                                ->orWhereIn('posts.author_id', $viewer->following()->select('users.id'));
                        });
                })->orWhere(function (Builder $query) use ($viewer): void {
                    $query->where('posts.visibility', 'group')
                        ->whereHas('group', fn (Builder $group) => $group->whereHas(
                            'memberships',
                            fn (Builder $membership) => $membership->where('user_id', $viewer->id)->where('status', 'active'),
                        ));
                });
            });
    }
}
