<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ConversationQuery
{
    public function visibleTo(User $viewer): Builder
    {
        return Conversation::query()
            ->where(function (Builder $query) use ($viewer): void {
                $query->where(function (Builder $query) use ($viewer): void {
                    $query->where('type', 'direct')
                        ->whereHas('participants', fn (Builder $participant) => $participant->where('user_id', $viewer->id));
                })->orWhere(function (Builder $query) use ($viewer): void {
                    $query->where('type', 'group')->whereHas('group', fn (Builder $group) => $group->whereHas(
                        'memberships',
                        fn (Builder $membership) => $membership->where('user_id', $viewer->id)->where('status', 'active'),
                    ));
                });
            })
            ->with(['participants.user', 'lastMessage.sender', 'lastMessage.attachments.uploader', 'group.memberships' => fn ($query) => $query->where('status', 'active')->with('user')])
            ->withCount(['messages as unread_count' => fn (Builder $query) => $query
                ->where('sender_id', '!=', $viewer->id)
                ->whereRaw('messages.id > COALESCE((SELECT last_read_message_id FROM conversation_participants WHERE conversation_participants.conversation_id = messages.conversation_id AND conversation_participants.user_id = ?), 0)', [$viewer->id])]);
    }
}
