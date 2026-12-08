<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\AppNotification;
use App\Support\ScopedCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'type' => ['sometimes', Rule::in([
                'post_liked', 'comment_added', 'comment_replied', 'user_followed', 'group_invite',
                'group_join_request', 'message_received', 'discussion_answered', 'ai_reply_completed', 'ai_reply_failed',
            ])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $viewer = $request->user();
        $scope = 'notifications:'.$viewer->public_id.':'.($input['type'] ?? '');
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $query = AppNotification::query()->where('user_id', $viewer->id)->with('actor');
        if (isset($input['type'])) {
            $query->where('type', $input['type']);
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => NotificationResource::collection($page->items())->resolve($request),
            'meta' => [
                'next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null,
                'has_more' => $page->hasMorePages(),
                'unread_count' => $this->unreadCount($viewer->id),
            ],
        ]);
    }

    public function read(Request $request, string $notificationId): JsonResponse
    {
        $notification = AppNotification::query()->where('user_id', $request->user()->id)
            ->where('public_id', $notificationId)->firstOrFail();
        if (! $notification->read_at) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return response()->json(['data' => ['read' => true], 'meta' => (object) []]);
    }

    public function readAll(Request $request): JsonResponse
    {
        AppNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['unread_count' => $this->unreadCount($request->user()->id)], 'meta' => (object) []]);
    }

    public function count(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread_count' => $this->unreadCount($request->user()->id)], 'meta' => (object) []]);
    }

    private function unreadCount(int $userId): int
    {
        return AppNotification::query()->where('user_id', $userId)->whereNull('read_at')->count();
    }
}
