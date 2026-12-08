<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\ConversationParticipant;
use App\Models\Group;
use App\Models\Message;
use App\Services\AttachmentService;
use App\Services\ConversationQuery;
use App\Services\NotificationService;
use App\Support\ScopedCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MessageController extends Controller
{
    public function index(Request $request, string $conversationId, ConversationQuery $conversations): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $conversation = $conversations->visibleTo($request->user())->where('public_id', $conversationId)->firstOrFail();
        $scope = 'messages:'.$conversation->public_id.':'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = $conversation->messages()->with([
            'sender', 'conversation.participants', 'conversation.group.memberships' => fn ($query) => $query->where('status', 'active'), 'attachments.uploader',
        ])->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => MessageResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, string $conversationId, ConversationQuery $conversations, NotificationService $notifications, AttachmentService $attachments): JsonResponse
    {
        $conversation = $conversations->visibleTo($request->user())->where('public_id', $conversationId)->firstOrFail();
        $input = $request->validate([
            'body' => ['required', 'string', 'max:5000', 'regex:/\S/u'],
            'attachment_ids' => ['nullable', 'array', 'list', 'max:5'],
            'attachment_ids.*' => ['required', 'string', 'max:30', 'distinct'],
        ]);
        $message = DB::transaction(function () use ($conversation, $request, $input, $notifications, $attachments): Message {
            if ($conversation->type === 'group') {
                $group = Group::query()->whereKey($conversation->group_id)->lockForUpdate()->first();
                $membership = $group?->memberships()->where('user_id', $request->user()->id)
                    ->where('status', 'active')->lockForUpdate()->first();
                if (! $membership) {
                    abort(404);
                }
            } else {
                ConversationParticipant::query()->where('conversation_id', $conversation->id)
                    ->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            }
            $message = new Message(['body' => $input['body']]);
            $message->conversation()->associate($conversation);
            $message->sender()->associate($request->user());
            $message->save();
            $attachments->attach($request->user(), $input['attachment_ids'] ?? [], $message);
            $conversation->touch();
            $recipientIds = $conversation->type === 'group'
                ? $conversation->group->memberships->pluck('user_id')
                : $conversation->participants->pluck('user_id');
            $notifications->createMany($recipientIds, $request->user(), 'message_received', 'conversation', $conversation->public_id, 'Pesan baru');

            return $message;
        });
        $message->load(['sender', 'conversation.participants', 'conversation.group.memberships' => fn ($query) => $query->where('status', 'active'), 'attachments.uploader']);

        return response()->json(['data' => ['message' => new MessageResource($message)], 'meta' => (object) []], 201);
    }

    public function read(Request $request, string $conversationId, ConversationQuery $conversations): JsonResponse
    {
        $conversation = $conversations->visibleTo($request->user())->where('public_id', $conversationId)->firstOrFail();
        $input = $request->validate(['through_message_id' => ['nullable', 'string', 'max:30']]);
        $target = isset($input['through_message_id'])
            ? $conversation->messages()->where('public_id', $input['through_message_id'])->first()
            : $conversation->messages()->latest('id')->first();
        if (isset($input['through_message_id']) && ! $target) {
            throw ValidationException::withMessages(['through_message_id' => 'Pesan tidak ditemukan pada percakapan ini.']);
        }
        DB::transaction(function () use ($conversation, $request, $target): void {
            DB::table('conversation_participants')->upsert([[
                'conversation_id' => $conversation->id,
                'user_id' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['conversation_id', 'user_id'], ['updated_at']);
            $participant = ConversationParticipant::query()->where('conversation_id', $conversation->id)
                ->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($target && $target->id > ($participant->last_read_message_id ?? 0)) {
                $participant->update(['last_read_message_id' => $target->id]);
            }
        });
        $conversation = $conversations->visibleTo($request->user())->findOrFail($conversation->id);

        return response()->json(['data' => ['unread_count' => (int) $conversation->unread_count], 'meta' => (object) []]);
    }
}
