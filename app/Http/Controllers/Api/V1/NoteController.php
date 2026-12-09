<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Note\NoteReorderRequest;
use App\Http\Requests\Note\NoteStoreRequest;
use App\Http\Requests\Note\NoteUpdateRequest;
use App\Http\Resources\NoteResource;
use App\Services\NoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NoteController extends Controller
{
    public function __construct(private readonly NoteService $notes) {}

    /**
     * GET /api/v1/notes?search=&tag=&parent_id=&per_page=
     * Pinned first, then most recently edited. parent_id=root lists top-level pages only.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $parentId = match (true) {
            $request->query('parent_id') === 'root' => 'root',
            $request->filled('parent_id') => $request->integer('parent_id'),
            default => null,
        };

        return NoteResource::collection($this->notes->list(
            $request->user(),
            $request->query('search'),
            $request->query('tag'),
            $parentId,
            $this->perPage($request, 20),
        ));
    }

    /** POST /api/v1/notes -> 201 */
    public function store(NoteStoreRequest $request): JsonResponse
    {
        $note = $this->notes->create($request->user(), $request->validated());

        return (new NoteResource($note))->response()->setStatusCode(201);
    }

    /** GET /api/v1/notes/{id} (404 if the note belongs to another user) */
    public function show(Request $request, int $id): NoteResource
    {
        return new NoteResource($this->notes->get($request->user(), $id));
    }

    /** PUT|PATCH /api/v1/notes/{id} */
    public function update(NoteUpdateRequest $request, int $id): NoteResource
    {
        return new NoteResource($this->notes->update($request->user(), $id, $request->validated()));
    }

    /**
     * POST /api/v1/notes/reorder {parent_id, ids}
     * Puts the listed pages under parent_id (null = top level), in that order. Returns the pages that changed.
     */
    public function reorder(NoteReorderRequest $request): AnonymousResourceCollection
    {
        $data = $request->validated();

        return NoteResource::collection($this->notes->reorder($request->user(), $data['parent_id'], $data['ids']));
    }

    /** DELETE /api/v1/notes/{id} -> 204 (sub-pages are deleted too) */
    public function destroy(Request $request, int $id): Response
    {
        $this->notes->delete($request->user(), $id);

        return response()->noContent();
    }
}
