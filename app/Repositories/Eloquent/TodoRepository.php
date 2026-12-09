<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\TodoRepositoryInterface;
use App\Models\Todo;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Todo>
 */
class TodoRepository extends BaseRepository implements TodoRepositoryInterface
{
    public function __construct(Todo $model)
    {
        parent::__construct($model);
    }

    public function paginateForUser(User $user, string $status, int $perPage): LengthAwarePaginator
    {
        $query = $user->todos();

        match ($status) {
            'open' => $query->open(),
            'done' => $query->done(),
            'overdue' => $query->overdue(),
            default => null,
        };

        return $query
            ->orderBy('is_done')
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function searchForUser(User $user, string $term, int $limit): Collection
    {
        return $this->titleMatchesFirst($user->todos()->search($term)->orderBy('is_done'), $term)
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->limit($limit)
            ->get();
    }

    public function findForUser(User $user, int $id): Todo
    {
        return $user->todos()->findOrFail($id);
    }

    public function dueBetweenForUser(User $user, DateTimeInterface $from, DateTimeInterface $to): Collection
    {
        return $user->todos()
            ->whereNotNull('due_at')
            ->where('due_at', '>=', $from)
            ->where('due_at', '<', $to)
            ->orderBy('due_at')
            ->get();
    }
}
