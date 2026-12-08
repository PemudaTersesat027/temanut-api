<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Services\PostQuery;
use App\Support\ScopedCursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeedController extends Controller
{
    public function __invoke(Request $request, PostQuery $posts): JsonResponse
    {
        $input = $request->validate([
            'filter' => ['sometimes', Rule::in(['for_you', 'latest', 'following', 'groups'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
            'group_id' => ['nullable', 'string', 'max:30'],
        ]);
        $filter = $input['filter'] ?? 'for_you';
        if ($filter !== 'groups' && ! empty($input['group_id'])) {
            abort(400, 'Filter grup hanya berlaku untuk feed grup.');
        }

        $viewer = $request->user();
        $scope = $request->path().':'.$viewer->public_id.':'.$filter.':'.($input['group_id'] ?? '');
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $query = $posts->visibleTo($viewer);
        if ($filter === 'groups') {
            $query->where('posts.visibility', 'group');
            if (! empty($input['group_id'])) {
                $query->whereHas('group', fn (Builder $group) => $group->where('public_id', $input['group_id']));
            }
        }
        if ($filter === 'following') {
            $query->where(function (Builder $query) use ($viewer): void {
                $query->whereIn('posts.author_id', $viewer->following()->select('users.id'))
                    ->orWhere(function (Builder $query): void {
                        $query->where('posts.visibility', 'public')
                            ->whereHas('author', fn (Builder $query) => $query->whereIn('account_type', ['developer', 'official']));
                    });
            });
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => PostResource::collection($page->items())->resolve($request),
            'meta' => [
                'next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null,
                'has_more' => $page->hasMorePages(),
            ],
        ]);
    }
}
