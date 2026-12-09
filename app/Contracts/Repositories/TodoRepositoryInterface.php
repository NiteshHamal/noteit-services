<?php

namespace App\Contracts\Repositories;

use App\Models\Todo;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends RepositoryInterface<Todo>
 */
interface TodoRepositoryInterface extends RepositoryInterface
{
    /**
     * Open first, soonest due first, no due date last.
     *
     * @param  'all'|'open'|'done'|'overdue'  $status
     * @return LengthAwarePaginator<int, Todo>
     */
    public function paginateForUser(User $user, string $status, int $perPage): LengthAwarePaginator;

    /**
     * Best matches for a quick search: open before done, title matches first.
     *
     * @return Collection<int, Todo>
     */
    public function searchForUser(User $user, string $term, int $limit): Collection;

    public function findForUser(User $user, int $id): Todo;

    /**
     * One user's to-dos due in [from, to).
     *
     * @return Collection<int, Todo>
     */
    public function dueBetweenForUser(User $user, DateTimeInterface $from, DateTimeInterface $to): Collection;
}
