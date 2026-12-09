<?php

namespace App\Services;

use App\Contracts\Repositories\EventRepositoryInterface;
use App\Contracts\Repositories\NoteRepositoryInterface;
use App\Contracts\Repositories\TodoRepositoryInterface;
use App\Models\Event;
use App\Models\Note;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Quick search (the ⌘K box): one query over a user's pages, to-dos and events.
 */
class SearchService
{
    public function __construct(
        private readonly NoteRepositoryInterface $notes,
        private readonly TodoRepositoryInterface $todos,
        private readonly EventRepositoryInterface $events,
    ) {}

    /**
     * @return array{notes: Collection<int, Note>, todos: Collection<int, Todo>, events: Collection<int, Event>}
     */
    public function search(User $user, string $term, int $limit): array
    {
        $term = trim($term);

        return [
            'notes' => $this->notes->searchForUser($user, $term, $limit),
            'todos' => $this->todos->searchForUser($user, $term, $limit),
            'events' => $this->events->searchForUser($user, $term, $limit),
        ];
    }
}
