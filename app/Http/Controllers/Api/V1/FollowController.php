<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FollowController extends Controller
{
    public function store(Request $request, string $userId, NotificationService $notifications): JsonResponse
    {
        $target = User::query()->whereIn('account_type', ['student', 'developer', 'official'])->where('public_id', $userId)->firstOrFail();
        if ($target->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Anda tidak dapat mengikuti diri sendiri.']);
        }

        DB::transaction(function () use ($request, $target, $notifications): void {
            $inserted = DB::table('user_follows')->insertOrIgnore([
                'follower_id' => $request->user()->id,
                'followed_id' => $target->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($inserted) {
                $notifications->create($target, $request->user(), 'user_followed', 'user', $request->user()->public_id, 'Pengikut baru');
            }
        });

        return $this->response($request, $target, true);
    }

    public function destroy(Request $request, string $userId): JsonResponse
    {
        $target = User::query()->whereIn('account_type', ['student', 'developer', 'official'])->where('public_id', $userId)->firstOrFail();
        DB::table('user_follows')->where('follower_id', $request->user()->id)
            ->where('followed_id', $target->id)->delete();

        return $this->response($request, $target, false);
    }

    private function response(Request $request, User $target, bool $following): JsonResponse
    {
        return response()->json([
            'data' => [
                'viewer_is_following' => $following,
                'followers_count' => $target->followers()->count(),
                'viewer_following_count' => $request->user()->following()->count(),
            ],
            'meta' => (object) [],
        ]);
    }
}
