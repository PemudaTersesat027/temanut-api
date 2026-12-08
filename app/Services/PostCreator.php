<?php

namespace App\Services;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostCreator
{
    public function __construct(private AttachmentService $attachments, private AiEnqueuer $ai) {}

    /**
     * @param  array{body: string, kind: string, category: string, visibility: string, group_id?: ?string, poll?: ?array}  $data
     */
    public function create(User $author, array $data): Post
    {
        $group = null;
        if ($data['visibility'] === 'group') {
            $group = Group::query()->where('public_id', $data['group_id'] ?? null)
                ->whereHas('memberships', fn ($query) => $query->where('user_id', $author->id)->where('status', 'active'))
                ->first();
            if (! $group) {
                throw ValidationException::withMessages(['group_id' => 'Grup tidak tersedia.']);
            }
        }

        return DB::transaction(function () use ($data, $author, $group): Post {
            if ($group) {
                $group = Group::query()->whereKey($group->id)->lockForUpdate()->first();
                $membership = $group?->memberships()->where('user_id', $author->id)->where('status', 'active')->lockForUpdate()->first();
                if (! $membership) {
                    throw ValidationException::withMessages(['group_id' => 'Grup tidak tersedia.']);
                }
            }
            $post = new Post(collect($data)->only(['body', 'kind', 'category', 'visibility'])->all());
            $post->author()->associate($author);
            if ($group) {
                $post->group()->associate($group);
            }
            $post->save();
            $this->attachments->attach($author, $data['attachment_ids'] ?? [], $post);
            if ($data['kind'] === 'poll') {
                $pollData = $data['poll'];
                $poll = $post->poll()->create([
                    'question' => $pollData['question'],
                    'closes_at' => $pollData['closes_at'] ?? null,
                ]);
                foreach ($pollData['options'] as $position => $label) {
                    $poll->options()->create(['label' => $label, 'position' => $position]);
                }
            }
            $this->ai->enqueue($post, $author);

            return $post;
        });
    }
}
