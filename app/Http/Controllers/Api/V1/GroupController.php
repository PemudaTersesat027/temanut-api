<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\GroupResource;
use App\Http\Resources\PostResource;
use App\Models\Group;
use App\Services\AttachmentService;
use App\Services\GroupQuery;
use App\Services\PostQuery;
use App\Support\ScopedCursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GroupController extends Controller
{
    public function index(Request $request, GroupQuery $groups): JsonResponse
    {
        $input = $request->validate([
            'scope' => ['sometimes', Rule::in(['joined', 'discover'])],
            'category' => ['sometimes', Rule::in(['study_program', 'course', 'cohort', 'interest', 'general'])],
            'q' => ['sometimes', 'string', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $viewer = $request->user();
        $scope = json_encode(['groups', $viewer->public_id, $input['scope'] ?? 'discover', $input['category'] ?? null, $input['q'] ?? null], JSON_THROW_ON_ERROR);
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $query = $groups->visibleTo($viewer);
        if (($input['scope'] ?? 'discover') === 'joined') {
            $query->whereHas('memberships', fn (Builder $query) => $query->where('user_id', $viewer->id)->where('status', 'active'));
        } else {
            $query->where('privacy', 'public');
        }
        if (isset($input['category'])) {
            $query->where('category', $input['category']);
        }
        if (isset($input['q'])) {
            $query->where('name', 'like', '%'.$input['q'].'%');
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => GroupResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, GroupQuery $groups): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/\S/u'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(['study_program', 'course', 'cohort', 'interest', 'general'])],
            'privacy' => ['required', Rule::in(['public', 'private'])],
        ]);
        $group = DB::transaction(function () use ($request, $input): Group {
            $group = new Group($input);
            $group->creator()->associate($request->user());
            $group->save();
            $group->memberships()->create(['user_id' => $request->user()->id, 'role' => 'owner', 'status' => 'active']);

            return $group;
        });
        $group = $groups->visibleTo($request->user())->findOrFail($group->id);

        return response()->json(['data' => ['group' => new GroupResource($group)], 'meta' => (object) []], 201);
    }

    public function show(Request $request, string $groupId, GroupQuery $groups): JsonResponse
    {
        $group = $groups->visibleTo($request->user())->where('groups.public_id', $groupId)->firstOrFail();

        return response()->json(['data' => ['group' => new GroupResource($group)], 'meta' => (object) []]);
    }

    public function update(Request $request, string $groupId, GroupQuery $groups, AttachmentService $attachments): JsonResponse
    {
        $group = $groups->visibleTo($request->user())->where('groups.public_id', $groupId)->firstOrFail();
        Gate::authorize('update', $group);
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', 'regex:/\S/u'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'privacy' => ['sometimes', Rule::in(['public', 'private'])],
            'cover_attachment_id' => ['sometimes', 'nullable', 'string', 'max:30', 'different:avatar_attachment_id'],
            'avatar_attachment_id' => ['sometimes', 'nullable', 'string', 'max:30', 'different:cover_attachment_id'],
        ]);
        DB::transaction(function () use ($group, $request, $input, $attachments): void {
            Group::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();
            foreach (['avatar', 'cover'] as $slot) {
                $key = $slot.'_attachment_id';
                if (array_key_exists($key, $input)) {
                    $attachments->attachGroup($request->user(), $group, $slot, $input[$key]);
                }
            }
            $group->update(collect($input)->only(['name', 'description', 'privacy'])->all());
        });
        $group = $groups->visibleTo($request->user())->findOrFail($group->id);

        return response()->json(['data' => ['group' => new GroupResource($group)], 'meta' => (object) []]);
    }

    public function destroy(Request $request, string $groupId, GroupQuery $groups): JsonResponse
    {
        $group = $groups->visibleTo($request->user())->where('groups.public_id', $groupId)->firstOrFail();
        Gate::authorize('delete', $group);
        $group->delete();

        return response()->json(['data' => ['deleted' => true], 'meta' => (object) []]);
    }

    public function posts(Request $request, string $groupId, GroupQuery $groups, PostQuery $posts): JsonResponse
    {
        $input = $request->validate([
            'filter' => ['sometimes', Rule::in(['latest'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $group = $groups->visibleTo($request->user())->where('groups.public_id', $groupId)->firstOrFail();
        if (! $group->memberships->first()) {
            abort(404);
        }
        $scope = 'group-posts:'.$group->public_id.':'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = $posts->visibleTo($request->user())->where('posts.group_id', $group->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => PostResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }
}
