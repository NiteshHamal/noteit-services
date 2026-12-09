<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Todo\TodoStoreRequest;
use App\Http\Requests\Todo\TodoUpdateRequest;
use App\Http\Resources\TodoResource;
use App\Services\TodoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TodoController extends Controller
{
    public function __construct(private readonly TodoService $todos) {}

    /**
     * GET /api/v1/todos?status=all|open|done|overdue&per_page=
     * Open items first, soonest due date first, items without a due date last.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return TodoResource::collection($this->todos->list(
            $request->user(),
            (string) $request->query('status', 'all'),
            $this->perPage($request, 50),
        ));
    }

    /** POST /api/v1/todos -> 201 */
    public function store(TodoStoreRequest $request): JsonResponse
    {
        $todo = $this->todos->create($request->user(), $request->validated());

        return (new TodoResource($todo))->response()->setStatusCode(201);
    }

    /** GET /api/v1/todos/{id} */
    public function show(Request $request, int $id): TodoResource
    {
        return new TodoResource($this->todos->get($request->user(), $id));
    }

    /** PUT|PATCH /api/v1/todos/{id} - e.g. PATCH {"is_done": true} ticks an item off */
    public function update(TodoUpdateRequest $request, int $id): TodoResource
    {
        return new TodoResource($this->todos->update($request->user(), $id, $request->validated()));
    }

    /** DELETE /api/v1/todos/{id} -> 204 */
    public function destroy(Request $request, int $id): Response
    {
        $this->todos->delete($request->user(), $id);

        return response()->noContent();
    }
}
