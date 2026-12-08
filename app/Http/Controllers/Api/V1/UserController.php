<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\PostVisibility;
use App\Support\ApiCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(private PostVisibility $visibility) {}

    public function suggestions(Request $request): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $viewer = $request->user();
        $scope = 'suggestions:'.$viewer->public_id.':'.($viewer->study_program ?? '');
        $lastId = isset($input['cursor']) ? ApiCursor::decode($input['cursor'], $scope) : 0;
        $limit = (int) ($input['limit'] ?? 20);
        $users = User::query()->where('id', '>', $lastId)->where('id', '!=', $viewer->id)
            ->whereIn('account_type', ['student', 'developer', 'official'])
            ->whereNotIn('id', DB::table('user_follows')->select('followed_id')->where('follower_id', $viewer->id))
            ->where(function ($query) use ($viewer): void {
                $query->whereIn('account_type', ['developer', 'official']);
                if ($viewer->study_program !== null && $viewer->study_program !== '') {
                    $query->orWhere('study_program', $viewer->study_program);
                }
                $query->orWhereExists(function ($query) use ($viewer): void {
                    $query->selectRaw('1')->from('group_memberships as mine')
                        ->join('group_memberships as other', 'other.group_id', '=', 'mine.group_id')
                        ->join('groups', 'groups.id', '=', 'mine.group_id')
                        ->where('mine.user_id', $viewer->id)->where('mine.status', 'active')
                        ->where('other.status', 'active')->whereNull('groups.deleted_at')
                        ->whereColumn('other.user_id', 'users.id');
                });
                $query->orWhereExists(function ($query) use ($viewer): void {
                    $query->selectRaw('1')->from('user_follows as mine')
                        ->join('user_follows as other', 'other.follower_id', '=', 'mine.follower_id')
                        ->where('mine.followed_id', $viewer->id)
                        ->whereColumn('other.followed_id', 'users.id');
                });
            })->withCount(['followers', 'following', 'posts' => fn ($query) => $this->visibility->apply($query, $viewer)])
            ->orderBy('id')->limit($limit + 1)->get();
        $hasMore = $users->count() > $limit;
        if ($hasMore) {
            $users->pop();
        }

        $sharedGroups = DB::table('group_memberships as mine')
            ->join('group_memberships as other', 'other.group_id', '=', 'mine.group_id')
            ->join('groups', 'groups.id', '=', 'mine.group_id')
            ->where('mine.user_id', $viewer->id)->where('mine.status', 'active')->where('other.status', 'active')
            ->whereNull('groups.deleted_at')->whereIn('other.user_id', $users->modelKeys())
            ->distinct()->pluck('other.user_id')->map(fn ($id) => (string) $id)->all();
        $mutuals = DB::table('user_follows as mine')
            ->join('user_follows as other', 'other.follower_id', '=', 'mine.follower_id')
            ->where('mine.followed_id', $viewer->id)->whereIn('other.followed_id', $users->modelKeys())
            ->distinct()->pluck('other.followed_id')->map(fn ($id) => (string) $id)->all();
        $data = $users->map(function (User $user) use ($request, $viewer, $sharedGroups, $mutuals): ?array {
            $user->setAttribute('viewer_is_following', false);
            $reason = match (true) {
                $user->account_type === 'official' => ['code' => 'official_account', 'label' => 'Akun resmi TemanUT'],
                $user->account_type === 'developer' => ['code' => 'developer_account', 'label' => 'Developer TemanUT'],
                $viewer->study_program !== null && $viewer->study_program !== '' && $viewer->study_program === $user->study_program => ['code' => 'same_study_program', 'label' => 'Program studi sama denganmu'],
                in_array((string) $user->id, $sharedGroups, true) => ['code' => 'same_group', 'label' => 'Memiliki grup bersama'],
                in_array((string) $user->id, $mutuals, true) => ['code' => 'mutual_followers', 'label' => 'Memiliki pengikut bersama'],
                default => null,
            };

            return $reason ? ['user' => (new UserResource($user))->resolve($request), 'reason' => $reason] : null;
        })->filter()->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $hasMore ? ApiCursor::encode($scope, $users->last()->id) : null,
                'has_more' => $hasMore,
            ],
        ]);
    }

    public function show(Request $request, string $username): JsonResponse
    {
        $user = User::query()->withCount([
            'followers',
            'following',
            'posts' => fn ($query) => $this->visibility->apply($query, $request->user()),
        ])->whereIn('account_type', ['student', 'developer', 'official'])->where('username', $username)->firstOrFail();
        $user->setAttribute('viewer_is_following', $user->followers()->whereKey($request->user()->id)->exists());

        return response()->json(['data' => ['user' => new UserResource($user)], 'meta' => (object) []]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        if (array_key_exists('name', $data)) {
            $data['full_name'] = $data['name'];
            unset($data['name']);
        }
        $user->update($data);
        $user->loadCount(['followers', 'following', 'posts' => fn ($query) => $this->visibility->apply($query, $user)]);
        $user->setAttribute('viewer_is_following', false);

        return response()->json(['data' => ['user' => new UserResource($user)], 'meta' => (object) []]);
    }

    public function followers(Request $request, string $username): JsonResponse
    {
        return $this->followList($request, $username, 'followers');
    }

    public function following(Request $request, string $username): JsonResponse
    {
        return $this->followList($request, $username, 'following');
    }

    private function followList(Request $request, string $username, string $type): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $target = User::query()->whereIn('account_type', ['student', 'developer', 'official'])->where('username', $username)->firstOrFail();
        $scope = implode(':', [$type, $target->public_id, $request->user()->public_id]);
        $lastId = isset($input['cursor']) ? ApiCursor::decode($input['cursor'], $scope) : 0;
        $limit = (int) ($input['limit'] ?? 20);
        $query = $type === 'followers' ? $target->followers() : $target->following();
        $users = $query->where('users.id', '>', $lastId)->orderBy('users.id')
            ->withCount([
                'followers',
                'following',
                'posts' => fn ($query) => $this->visibility->apply($query, $request->user()),
            ])->limit($limit + 1)->get();
        $hasMore = $users->count() > $limit;
        if ($hasMore) {
            $users->pop();
        }

        $followingIds = DB::table('user_follows')->where('follower_id', $request->user()->id)
            ->whereIn('followed_id', $users->modelKeys())->pluck('followed_id')->all();
        $users->each(fn (User $user) => $user->setAttribute('viewer_is_following', in_array($user->id, $followingIds, true)));
        $nextCursor = $hasMore ? ApiCursor::encode($scope, $users->last()->id) : null;

        return response()->json([
            'data' => UserResource::collection($users)->resolve($request),
            'meta' => ['next_cursor' => $nextCursor, 'has_more' => $hasMore],
        ]);
    }
}
