<?php

namespace App\Http\Controllers\Api\V1;

use App\DataTransferObjects\Occurrence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calendar\CalendarRangeRequest;
use App\Http\Resources\TodoResource;
use App\Services\CalendarService;
use App\Support\Time;
use Illuminate\Http\JsonResponse;

class CalendarController extends Controller
{
    public function __construct(private readonly CalendarService $calendar) {}

    /**
     * GET /api/v1/calendar?from=<ISO date-time>&to=<ISO date-time>
     *
     * Returns, for the requested window:
     *  - events:    every occurrence (recurring events are expanded by RecurrenceService)
     *  - todos:     to-dos whose due date falls in the window
     *  - conflicts: pairs of overlapping occurrences (found by ConflictService)
     */
    public function __invoke(CalendarRangeRequest $request): JsonResponse
    {
        $window = $this->calendar->window(
            $request->user(),
            Time::toUtc($request->validated('from')),
            Time::toUtc($request->validated('to')),
        );

        return response()->json([
            'data' => [
                'events' => array_map(fn (Occurrence $o) => $o->toArray(), $window->occurrences),
                'todos' => TodoResource::collection($window->todos)->resolve($request),
                'conflicts' => array_map(fn (array $pair) => [
                    'first' => $pair['first']->toArray(),
                    'second' => $pair['second']->toArray(),
                ], $window->conflicts),
            ],
            'meta' => [
                'from' => $window->from->toIso8601String(),
                'to' => $window->to->toIso8601String(),
            ],
        ]);
    }
}
