<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Search\SearchRequest;
use App\Http\Resources\EventResource;
use App\Http\Resources\NoteResource;
use App\Http\Resources\TodoResource;
use App\Services\SearchService;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    public function __construct(private readonly SearchService $search) {}

    /**
     * GET /api/v1/search?q=<text>&limit=<1-20, default 5>
     *
     * The signed-in user's best-matching pages, to-dos and events (title or body/description contains q).
     */
    public function __invoke(SearchRequest $request): JsonResponse
    {
        $results = $this->search->search(
            $request->user(),
            (string) $request->validated('q'),
            (int) $request->validated('limit', 5),
        );

        return response()->json([
            'data' => [
                'notes' => NoteResource::collection($results['notes'])->resolve($request),
                'todos' => TodoResource::collection($results['todos'])->resolve($request),
                'events' => EventResource::collection($results['events'])->resolve($request),
            ],
        ]);
    }
}
