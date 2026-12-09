<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\EventRepositoryInterface;
use App\Models\Event;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Event>
 */
class EventRepository extends BaseRepository implements EventRepositoryInterface
{
    public function __construct(Event $model)
    {
        parent::__construct($model);
    }

    public function paginateForUser(User $user, int $perPage): LengthAwarePaginator
    {
        return $user->events()->orderBy('starts_at')->paginate($perPage);
    }

    public function searchForUser(User $user, string $term, int $limit): Collection
    {
        return $this->titleMatchesFirst($user->events()->search($term), $term)
            ->orderByDesc('starts_at')
            ->limit($limit)
            ->get();
    }

    public function findForUser(User $user, int $id): Event
    {
        return $user->events()->findOrFail($id);
    }

    public function candidatesForWindow(?User $user, DateTimeInterface $from, DateTimeInterface $to): Collection
    {
        // Pre-filter in SQL; RecurrenceService then works out the exact occurrences.
        return $this->query()
            ->when($user, fn (Builder $q) => $q->where('user_id', $user->id))
            ->where('starts_at', '<', $to)
            ->where(function (Builder $q) use ($from) {
                $q->where('ends_at', '>', $from)
                    ->orWhere(function (Builder $q) use ($from) {
                        $q->where('recurrence', '!=', 'none')
                            ->where(function (Builder $q) use ($from) {
                                $q->whereNull('recurrence_until')
                                    ->orWhere('recurrence_until', '>=', $from->format('Y-m-d'));
                            });
                    });
            })
            ->get();
    }
}
