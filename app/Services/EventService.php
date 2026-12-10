<?php

namespace App\Services;

use App\Contracts\Repositories\EventRepositoryInterface;
use App\Models\Event;
use App\Models\User;
use App\Support\Time;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * Calendar events. One row is a whole series; CalendarService expands it into occurrences.
 */
class EventService
{
    public function __construct(private readonly EventRepositoryInterface $events) {}

    /** @return LengthAwarePaginator<int, Event> */
    public function list(User $user, int $perPage): LengthAwarePaginator
    {
        return $this->events->paginateForUser($user, $perPage);
    }

    public function get(User $user, int $id): Event
    {
        return $this->events->findForUser($user, $id);
    }

    /** @param  array<string, mixed>  $data  validated input */
    public function create(User $user, array $data): Event
    {
        $recurrence = $data['recurrence'] ?? 'none';

        /** @var Event */
        return $this->events->create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
            'location' => $data['location'] ?? null,
            'reminder_minutes' => $data['reminder_minutes'] ?? null,
            'starts_at' => Time::toUtc($data['starts_at']),
            'ends_at' => Time::toUtc($data['ends_at']),
            'all_day' => (bool) ($data['all_day'] ?? false),
            'recurrence' => $recurrence,
            'recurrence_interval' => $recurrence === 'none' ? 1 : ($data['recurrence_interval'] ?? 1),
            'recurrence_until' => $recurrence === 'none' ? null : Time::toDate($data['recurrence_until'] ?? null),
        ]);
    }

    /**
     * For a recurring event this changes the whole series.
     *
     * @param  array<string, mixed>  $data  validated input (any subset of fields)
     */
    public function update(User $user, int $id, array $data): Event
    {
        $event = $this->events->findForUser($user, $id);

        foreach (['starts_at', 'ends_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = Time::toUtc($data[$field]);
            }
        }
        if (array_key_exists('recurrence_until', $data)) {
            $data['recurrence_until'] = Time::toDate($data['recurrence_until']);
        }

        // A partial update can leave start and end inconsistent, so check the merged values.
        $starts = $data['starts_at'] ?? $event->starts_at;
        $ends = $data['ends_at'] ?? $event->ends_at;

        if ($ends <= $starts) {
            throw ValidationException::withMessages(['ends_at' => ['The end must be after the start.']]);
        }

        if (($data['recurrence'] ?? $event->recurrence) === 'none') {
            $data['recurrence_interval'] = 1;
            $data['recurrence_until'] = null;
        }

        $this->events->update($event, $data);

        return $event->fresh();
    }

    public function delete(User $user, int $id): void
    {
        $this->events->delete($this->events->findForUser($user, $id));
    }
}
