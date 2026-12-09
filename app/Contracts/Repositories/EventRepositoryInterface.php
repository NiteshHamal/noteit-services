<?php

namespace App\Contracts\Repositories;

use App\Models\Event;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends RepositoryInterface<Event>
 */
interface EventRepositoryInterface extends RepositoryInterface
{
    /** @return LengthAwarePaginator<int, Event> */
    public function paginateForUser(User $user, int $perPage): LengthAwarePaginator;

    /**
     * Best matches for a quick search: title matches first, then the latest start.
     *
     * @return Collection<int, Event>
     */
    public function searchForUser(User $user, string $term, int $limit): Collection;

    public function findForUser(User $user, int $id): Event;

    /**
     * Stored events (series) that can have an occurrence in [from, to): ones that overlap the window
     * themselves, plus recurring series still running at its start. Pass null for every user.
     *
     * @return Collection<int, Event>
     */
    public function candidatesForWindow(?User $user, DateTimeInterface $from, DateTimeInterface $to): Collection;
}
