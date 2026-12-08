<?php

namespace App\Services;

use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class GroupQuery
{
    public function visibleTo(User $viewer): Builder
    {
        return Group::query()
            ->where(function (Builder $query) use ($viewer): void {
                $query->where('privacy', 'public')
                    ->orWhereHas('memberships', fn (Builder $membership) => $membership->where('user_id', $viewer->id)->where('status', 'active'));
            })
            ->with(['creator', 'avatar', 'cover', 'memberships' => fn ($query) => $query->where('user_id', $viewer->id)->where('status', 'active')])
            ->withCount(['memberships as members_count' => fn (Builder $query) => $query->where('status', 'active')]);
    }
}
