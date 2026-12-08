<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DiscussionResource;
use App\Http\Resources\GroupResource;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\GroupQuery;
use App\Services\PostQuery;
use App\Services\PostVisibility;
use App\Support\ScopedCursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SearchController extends Controller
{
    public function __invoke(Request $request, PostQuery $posts, GroupQuery $groups, PostVisibility $visibility): JsonResponse
    {
        $input = $request->validate([
            'q' => ['required', 'string', 'min:1', 'max:100', 'regex:/\S/u'],
            'type' => ['required', Rule::in(['users', 'posts', 'groups', 'discussions'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $viewer = $request->user();
        $scope = json_encode(['search', $viewer->public_id, $input['type'], $input['q']], JSON_THROW_ON_ERROR);
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $term = '%'.$input['q'].'%';

        $query = match ($input['type']) {
            'users' => User::query()
                ->whereIn('account_type', ['student', 'developer', 'official'])
                ->where(fn (Builder $query) => $query->where('username', 'like', $term)->orWhere('full_name', 'like', $term))
                ->withCount(['followers', 'following', 'posts' => fn ($query) => $visibility->apply($query, $viewer)]),
            'groups' => $groups->visibleTo($viewer)->where('name', 'like', $term),
            'posts' => $posts->visibleTo($viewer)->where('posts.body', 'like', $term),
            'discussions' => $posts->visibleTo($viewer)->whereHas('discussion')
                ->where(fn (Builder $query) => $query->where('posts.body', 'like', $term)
                    ->orWhereHas('discussion', fn (Builder $discussion) => $discussion->where('title', 'like', $term))),
        };
        $page = $query->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $items = $page->items();
        if ($input['type'] === 'users') {
            $following = DB::table('user_follows')->where('follower_id', $viewer->id)
                ->whereIn('followed_id', collect($items)->pluck('id'))->pluck('followed_id')->all();
            foreach ($items as $user) {
                $user->setAttribute('viewer_is_following', in_array($user->id, $following, true));
            }
        }
        $resource = match ($input['type']) {
            'users' => UserResource::class,
            'groups' => GroupResource::class,
            'posts' => PostResource::class,
            'discussions' => DiscussionResource::class,
        };
        $next = $page->nextCursor();

        return response()->json([
            'data' => $resource::collection($items)->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }
}
