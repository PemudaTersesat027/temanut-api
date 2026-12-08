<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use App\Services\CourseAccess;
use App\Support\ScopedCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NoteController extends Controller
{
    public function index(Request $request, CourseAccess $access): JsonResponse
    {
        $input = $request->validate([
            'course_id' => ['sometimes', 'string', 'max:30'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        $scope = 'notes:'.$request->user()->public_id.':'.($input['course_id'] ?? '');
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $query = Note::query()->where('user_id', $request->user()->id)->with('course');
        if (isset($input['course_id'])) {
            $query->where('course_id', $access->forAssociation($request->user(), $input['course_id'])->id);
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => NoteResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, CourseAccess $access): JsonResponse
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200', 'regex:/\S/u'],
            'body' => ['required', 'string', 'max:10000', 'regex:/\S/u'],
            'course_id' => ['nullable', 'string', 'max:30'],
        ]);
        $course = $access->forAssociation($request->user(), $input['course_id'] ?? null);
        $note = new Note(collect($input)->only(['title', 'body'])->all());
        $note->owner()->associate($request->user());
        $note->course()->associate($course);
        $note->save();
        $note->load('course');

        return response()->json(['data' => ['note' => new NoteResource($note)], 'meta' => (object) []], 201);
    }

    public function update(Request $request, string $noteId, CourseAccess $access): JsonResponse
    {
        $note = Note::query()->where('user_id', $request->user()->id)->where('public_id', $noteId)->firstOrFail();
        $input = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200', 'regex:/\S/u'],
            'body' => ['sometimes', 'required', 'string', 'max:10000', 'regex:/\S/u'],
            'course_id' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        if (array_key_exists('course_id', $input)) {
            $note->course()->associate($access->forAssociation($request->user(), $input['course_id']));
        }
        $note->fill(collect($input)->only(['title', 'body'])->all())->save();
        $note->load('course');

        return response()->json(['data' => ['note' => new NoteResource($note)], 'meta' => (object) []]);
    }

    public function destroy(Request $request, string $noteId): JsonResponse
    {
        $note = Note::query()->where('user_id', $request->user()->id)->where('public_id', $noteId)->firstOrFail();
        $note->delete();

        return response()->json(['data' => ['deleted' => true], 'meta' => (object) []]);
    }
}
