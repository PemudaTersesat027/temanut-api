<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    public function create(User $recipient, ?User $actor, string $type, string $subjectType, string $subjectId, string $label): void
    {
        if ($actor?->is($recipient)) {
            return;
        }
        AppNotification::query()->create([
            'user_id' => $recipient->id,
            'actor_id' => $actor?->id,
            'type' => $type,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => $label,
        ]);
    }

    /**
     * @param  iterable<int>  $recipientIds
     */
    public function createMany(iterable $recipientIds, User $actor, string $type, string $subjectType, string $subjectId, string $label): void
    {
        $now = now();
        $rows = [];
        foreach ($recipientIds as $id) {
            if ($id === $actor->id) {
                continue;
            }
            $rows[] = [
                'public_id' => 'ntf_'.Str::ulid(),
                'user_id' => $id,
                'actor_id' => $actor->id,
                'type' => $type,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'subject_label' => $label,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($rows) === 100) {
                DB::table('app_notifications')->insert($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            DB::table('app_notifications')->insert($rows);
        }
    }
}
