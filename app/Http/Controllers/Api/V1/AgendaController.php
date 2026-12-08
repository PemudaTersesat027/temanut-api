<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AgendaResource;
use App\Models\Agenda;
use App\Services\CourseAccess;
use App\Support\ScopedCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AgendaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'from' => ['sometimes', 'date', 'regex:/(Z|[+-]\d{2}:\d{2})$/'],
            'to' => ['sometimes', 'date', 'regex:/(Z|[+-]\d{2}:\d{2})$/'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ]);
        if (isset($input['from'], $input['to']) && Carbon::parse($input['from'])->greaterThanOrEqualTo(Carbon::parse($input['to']))) {
            throw ValidationException::withMessages(['to' => 'Akhir rentang harus setelah awal.']);
        }
        $scope = json_encode(['agenda', $request->user()->public_id, $input['from'] ?? null, $input['to'] ?? null], JSON_THROW_ON_ERROR);
        $cursor = isset($input['cursor']) ? ScopedCursor::decode($scope, $input['cursor']) : null;
        $query = Agenda::query()->where('user_id', $request->user()->id)->with(['owner', 'course']);
        if (isset($input['from'])) {
            $query->where('starts_at', '>=', Carbon::parse($input['from'])->utc());
        }
        if (isset($input['to'])) {
            $query->where('starts_at', '<', Carbon::parse($input['to'])->utc());
        }
        $page = $query->orderBy('starts_at')->orderBy('id')
            ->cursorPaginate((int) ($input['limit'] ?? 20), ['*'], 'cursor', $cursor);
        $next = $page->nextCursor();

        return response()->json([
            'data' => AgendaResource::collection($page->items())->resolve($request),
            'meta' => ['next_cursor' => $next ? ScopedCursor::encode($scope, $next) : null, 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function store(Request $request, CourseAccess $access): JsonResponse
    {
        $input = $this->validated($request);
        $agenda = new Agenda(collect($input)->only(['title', 'type', 'starts_at', 'ends_at', 'notes'])->all());
        $agenda->owner()->associate($request->user());
        $agenda->course()->associate($access->forAssociation($request->user(), $input['course_id'] ?? null));
        $agenda->save();
        $agenda->load(['owner', 'course']);

        return response()->json(['data' => ['agenda' => new AgendaResource($agenda)], 'meta' => (object) []], 201);
    }

    public function update(Request $request, string $agendaId, CourseAccess $access): JsonResponse
    {
        $agenda = Agenda::query()->where('user_id', $request->user()->id)->where('public_id', $agendaId)->firstOrFail();
        $input = $this->validated($request, $agenda);
        if (array_key_exists('course_id', $input)) {
            $agenda->course()->associate($access->forAssociation($request->user(), $input['course_id']));
        }
        $agenda->fill(collect($input)->only(['title', 'type', 'starts_at', 'ends_at', 'notes'])->all())->save();
        $agenda->load(['owner', 'course']);

        return response()->json(['data' => ['agenda' => new AgendaResource($agenda)], 'meta' => (object) []]);
    }

    public function destroy(Request $request, string $agendaId): JsonResponse
    {
        $agenda = Agenda::query()->where('user_id', $request->user()->id)->where('public_id', $agendaId)->firstOrFail();
        $agenda->delete();

        return response()->json(['data' => ['deleted' => true], 'meta' => (object) []]);
    }

    private function validated(Request $request, ?Agenda $agenda = null): array
    {
        $prefix = $agenda ? 'sometimes' : 'required';
        $input = $request->validate([
            'title' => [$prefix, 'required', 'string', 'max:200', 'regex:/\S/u'],
            'type' => [$prefix, 'required', Rule::in(['study', 'deadline', 'personal'])],
            'starts_at' => [$prefix, 'required', 'date', 'regex:/(Z|[+-]\d{2}:\d{2})$/'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'regex:/(Z|[+-]\d{2}:\d{2})$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'course_id' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        $start = isset($input['starts_at']) ? Carbon::parse($input['starts_at'])->utc() : $agenda?->starts_at;
        $end = array_key_exists('ends_at', $input) ? ($input['ends_at'] ? Carbon::parse($input['ends_at'])->utc() : null) : $agenda?->ends_at;
        if ($end && $start && $end->lessThan($start)) {
            throw ValidationException::withMessages(['ends_at' => 'Waktu akhir tidak boleh sebelum waktu awal.']);
        }
        if (isset($input['starts_at'])) {
            $input['starts_at'] = $start;
        }
        if (array_key_exists('ends_at', $input)) {
            $input['ends_at'] = $end;
        }

        return $input;
    }
}
