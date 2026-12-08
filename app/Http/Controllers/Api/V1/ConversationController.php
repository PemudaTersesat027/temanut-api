<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\User;
use App\Services\ConversationQuery;
use App\Support\ScopedCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConversationController extends Controller
{
    public function index(Request $request, ConversationQuery $conversations): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $scope = 'conversations:'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = $conversations->visibleTo($request->user())->orderByDesc('updated_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => ConversationResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, ConversationQuery $conversations): JsonResponse
    {
        $input = $request->validate(['participant_id' => ['required', 'string', 'max:30']]);
        $viewer = $request->user();
        $other = User::query()->where('public_id', $input['participant_id'])
            ->whereIn('account_type', ['student', 'developer', 'official'])->firstOrFail();
        if ($viewer->is($other)) {
            throw ValidationException::withMessages(['participant_id' => 'Tidak dapat membuat percakapan dengan diri sendiri.']);
        }
        $ids = [$viewer->id, $other->id];
        sort($ids, SORT_NUMERIC);
        [$conversation, $created] = DB::transaction(function () use ($ids): array {
            $conversation = Conversation::query()->firstOrCreate(
                ['direct_key' => implode(':', $ids)],
                ['type' => 'direct'],
            );
            foreach ($ids as $id) {
                $conversation->participants()->firstOrCreate(['user_id' => $id]);
            }

            return [$conversation, $conversation->wasRecentlyCreated];
        });
        $conversation = $conversations->visibleTo($viewer)->findOrFail($conversation->id);

        return response()->json(['data' => ['conversation' => new ConversationResource($conversation)], 'meta' => (object) []], $created ? 201 : 200);
    }

    public function groupConversation(Request $request, string $groupId, ConversationQuery $conversations): JsonResponse
    {
        $group = Group::query()->where('public_id', $groupId)
            ->whereHas('memberships', fn ($query) => $query->where('user_id', $request->user()->id)->where('status', 'active'))
            ->firstOrFail();
        $conversation = Conversation::query()->firstOrCreate(['group_id' => $group->id], ['type' => 'group']);
        $created = $conversation->wasRecentlyCreated;
        $conversation = $conversations->visibleTo($request->user())->findOrFail($conversation->id);

        return response()->json(['data' => ['conversation' => new ConversationResource($conversation)], 'meta' => (object) []], $created ? 201 : 200);
    }
}
