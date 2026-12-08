<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use App\Services\GroupQuery;
use App\Services\NotificationService;
use App\Services\PostVisibility;
use App\Support\ApiCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GroupMembershipController extends Controller
{
    public function store(Request $request, string $groupId, NotificationService $notifications): JsonResponse
    {
        $group = Group::query()->where('public_id', $groupId)->firstOrFail();
        $status = $group->privacy === 'public' ? 'active' : 'pending';
        DB::transaction(function () use ($group, $request, $status, $notifications): void {
            $inserted = DB::table('group_memberships')->insertOrIgnore([
                'group_id' => $group->id,
                'user_id' => $request->user()->id,
                'role' => 'member',
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($inserted && $status === 'pending') {
                $notifications->create($group->creator, $request->user(), 'group_join_request', 'group', $group->public_id, 'Permintaan bergabung');
            }
        });
        $membership = $group->memberships()->where('user_id', $request->user()->id)->firstOrFail();

        return response()->json([
            'data' => [
                'viewer_is_member' => $membership->status === 'active',
                'viewer_role' => $membership->status === 'active' ? $membership->role : null,
                'request_status' => $membership->status === 'pending' ? 'pending' : null,
            ],
            'meta' => (object) [],
        ], $membership->status === 'pending' ? 202 : 200);
    }

    public function destroy(Request $request, string $groupId): JsonResponse
    {
        $group = Group::query()->where('public_id', $groupId)->firstOrFail();
        $membership = $group->memberships()->where('user_id', $request->user()->id)->first();
        if (! $membership && $group->privacy === 'private') {
            abort(404);
        }
        if ($membership?->role === 'owner') {
            throw ValidationException::withMessages(['membership' => 'Pemilik harus mengarsipkan grup sebelum keluar.']);
        }
        $membership?->delete();

        return response()->json([
            'data' => ['viewer_is_member' => false, 'viewer_role' => null, 'request_status' => null],
            'meta' => (object) [],
        ]);
    }

    public function approve(Request $request, string $groupId, string $userId, GroupQuery $groups): JsonResponse
    {
        $group = $groups->visibleTo($request->user())->where('public_id', $groupId)->firstOrFail();
        Gate::authorize('update', $group);
        $user = User::query()->where('public_id', $userId)->firstOrFail();
        $membership = $group->memberships()->where('user_id', $user->id)->firstOrFail();
        if ($membership->status === 'pending') {
            $membership->update(['status' => 'active']);
        }

        return response()->json(['data' => ['approved' => true], 'meta' => (object) []]);
    }

    public function updateRole(Request $request, string $groupId, string $userId, GroupQuery $groups): JsonResponse
    {
        $group = $groups->visibleTo($request->user())->where('public_id', $groupId)->firstOrFail();
        Gate::authorize('delete', $group);
        $input = $request->validate(['role' => ['required', Rule::in(['admin', 'member'])]]);
        $target = User::query()->where('public_id', $userId)->firstOrFail();
        $membership = $group->memberships()->where('user_id', $target->id)->where('status', 'active')->firstOrFail();
        if ($membership->role === 'owner') {
            throw ValidationException::withMessages(['role' => 'Peran pemilik tidak dapat diubah.']);
        }
        $membership->update(['role' => $input['role']]);

        return response()->json(['data' => ['role' => $membership->role], 'meta' => (object) []]);
    }

    public function members(Request $request, string $groupId, GroupQuery $groups, PostVisibility $visibility): JsonResponse
    {
        return $this->memberList($request, $groupId, $groups, $visibility, 'active');
    }

    public function requests(Request $request, string $groupId, GroupQuery $groups, PostVisibility $visibility): JsonResponse
    {
        return $this->memberList($request, $groupId, $groups, $visibility, 'pending');
    }

    private function memberList(Request $request, string $groupId, GroupQuery $groups, PostVisibility $visibility, string $status): JsonResponse
    {
        $input = $request->validate([
            'role' => ['sometimes', Rule::in(['owner', 'admin', 'member'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $group = $groups->visibleTo($request->user())->where('public_id', $groupId)->firstOrFail();
        if ($status === 'pending') {
            Gate::authorize('update', $group);
        }
        $scope = implode(':', ['group-members', $status, $group->public_id, $request->user()->public_id, $input['role'] ?? 'all']);
        $lastId = isset($input['cursor']) ? ApiCursor::decode($input['cursor'], $scope) : 0;
        $limit = (int) ($input['limit'] ?? 20);
        $query = GroupMembership::query()->where('group_id', $group->id)->where('status', $status)->where('id', '>', $lastId);
        if (isset($input['role'])) {
            $query->where('role', $input['role']);
        }
        $memberships = $query->with(['user' => fn ($query) => $query->withCount([
            'followers', 'following', 'posts' => fn ($query) => $visibility->apply($query, $request->user()),
        ])])->orderBy('id')->limit($limit + 1)->get();
        $hasMore = $memberships->count() > $limit;
        if ($hasMore) {
            $memberships->pop();
        }
        $following = DB::table('user_follows')->where('follower_id', $request->user()->id)
            ->whereIn('followed_id', $memberships->pluck('user_id'))->pluck('followed_id')->all();
        $data = $memberships->map(function (GroupMembership $membership) use ($request, $following): array {
            $membership->user->setAttribute('viewer_is_following', in_array($membership->user_id, $following, true));

            return [
                'user' => (new UserResource($membership->user))->resolve($request),
                'role' => $membership->role,
                'joined_at' => $membership->created_at?->utc()->toISOString(),
            ];
        });

        return response()->json([
            'data' => $data,
            'meta' => ['next_cursor' => $hasMore ? ApiCursor::encode($scope, $memberships->last()->id) : null, 'has_more' => $hasMore],
        ]);
    }
}
