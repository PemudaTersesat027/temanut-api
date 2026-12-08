<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CourseResource;
use App\Services\CourseAccess;
use App\Support\ScopedCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    public function index(Request $request, CourseAccess $access): JsonResponse
    {
        $input = $request->validate([
            'scope' => ['sometimes', Rule::in(['enrolled'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $scope = 'courses:'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = $access->query($request->user())->orderBy('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['courses.*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => CourseResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function show(Request $request, string $courseId, CourseAccess $access): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $course = $access->query($request->user())->where('courses.public_id', $courseId)->firstOrFail();
        $scope = 'course-modules:'.$course->public_id.':'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = DB::table('course_modules')->where('course_id', $course->id)->orderBy('position')->orderBy('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $modules = collect($page->items())
            ->map(fn ($module) => ['id' => $module->public_id, 'title' => $module->title, 'position' => $module->position]);
        $next = $page->nextCursor();

        return response()->json([
            'data' => ['course' => new CourseResource($course), 'modules' => $modules],
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function tasks(Request $request, string $courseId, CourseAccess $access): JsonResponse
    {
        return $this->items($request, $courseId, $access, 'tasks');
    }

    public function materials(Request $request, string $courseId, CourseAccess $access): JsonResponse
    {
        return $this->items($request, $courseId, $access, 'materials');
    }

    private function items(Request $request, string $courseId, CourseAccess $access, string $type): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $course = $access->query($request->user())->where('courses.public_id', $courseId)->firstOrFail();
        $scope = "course-$type:".$course->public_id.':'.$request->user()->public_id;
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $page = DB::table($type === 'tasks' ? 'course_tasks' : 'course_materials')
            ->where('course_id', $course->id)->orderBy('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $data = collect($page->items())->map(function ($item) use ($type): array {
            $fields = ['id' => $item->public_id, 'title' => $item->title];
            if ($type === 'tasks') {
                $fields['description'] = $item->description;
                $fields['due_at'] = $item->due_at ? Carbon::parse($item->due_at, 'UTC')->toISOString() : null;
            } else {
                $fields['body'] = $item->body;
            }

            return $fields;
        });
        $next = $page->nextCursor();

        return response()->json([
            'data' => $data,
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }
}
