<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Event\EventStoreRequest;
use App\Http\Requests\Event\EventUpdateRequest;
use App\Http\Resources\EventResource;
use App\Services\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class EventController extends Controller
{
    public function __construct(private readonly EventService $events) {}

    /** GET /api/v1/events - stored events (one row per series). Use /calendar for expanded occurrences. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return EventResource::collection($this->events->list($request->user(), $this->perPage($request, 50, 100)));
    }

    /** POST /api/v1/events -> 201 */
    public function store(EventStoreRequest $request): JsonResponse
    {
        $event = $this->events->create($request->user(), $request->validated());

        return (new EventResource($event))->response()->setStatusCode(201);
    }

    /** GET /api/v1/events/{id} */
    public function show(Request $request, int $id): EventResource
    {
        return new EventResource($this->events->get($request->user(), $id));
    }

    /** PUT|PATCH /api/v1/events/{id} - for a recurring event this changes the whole series */
    public function update(EventUpdateRequest $request, int $id): EventResource
    {
        return new EventResource($this->events->update($request->user(), $id, $request->validated()));
    }

    /** DELETE /api/v1/events/{id} -> 204 */
    public function destroy(Request $request, int $id): Response
    {
        $this->events->delete($request->user(), $id);

        return response()->noContent();
    }
}
