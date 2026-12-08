<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Group;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AttachmentService
{
    /**
     * Must be called inside the parent creation transaction.
     *
     * @param  list<string>  $ids
     */
    public function attach(User $owner, array $ids, Post|Message $parent): void
    {
        if ($ids === []) {
            return;
        }
        $attachments = Attachment::query()->where('uploaded_by', $owner->id)
            ->whereNull('post_id')->whereNull('message_id')->whereNull('group_id')->whereIn('public_id', $ids)
            ->lockForUpdate()->get();
        if ($attachments->count() !== count($ids)) {
            throw ValidationException::withMessages(['attachment_ids' => 'Satu atau lebih attachment tidak tersedia.']);
        }
        foreach ($attachments as $attachment) {
            if ($parent instanceof Post) {
                $attachment->post()->associate($parent);
            } else {
                $attachment->message()->associate($parent);
            }
            $attachment->save();
        }
    }

    public function attachGroup(User $owner, Group $group, string $slot, ?string $id): void
    {
        $existing = Attachment::query()->where('group_id', $group->id)->where('group_slot', $slot)->lockForUpdate()->first();
        if ($existing && $existing->public_id === $id) {
            return;
        }
        $replacement = $id ? Attachment::query()->where('uploaded_by', $owner->id)
            ->whereNull('post_id')->whereNull('message_id')->whereNull('group_id')->where('public_id', $id)->lockForUpdate()->first() : null;
        if ($id && ! $replacement) {
            throw ValidationException::withMessages([$slot.'_attachment_id' => 'Attachment tidak tersedia.']);
        }
        if ($replacement && ! str_starts_with($replacement->mime_type, 'image/')) {
            throw ValidationException::withMessages([$slot.'_attachment_id' => 'Attachment harus berupa gambar.']);
        }
        if ($existing) {
            $existing->forceFill(['group_id' => null, 'group_slot' => null])->save();
        }
        if ($replacement) {
            $replacement->forceFill(['group_id' => $group->id, 'group_slot' => $slot])->save();
        }
    }
}
