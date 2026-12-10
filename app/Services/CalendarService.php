<?php

namespace App\Services;

use App\Contracts\Repositories\EventRepositoryInterface;
use App\Contracts\Repositories\TodoRepositoryInterface;
use App\DataTransferObjects\CalendarWindow;
use App\DataTransferObjects\Occurrence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Builds a calendar window: expands recurring events (RecurrenceService), adds due to-dos
 * and finds clashes (ConflictService).
 */
class CalendarService
{
    public function __construct(
        private readonly EventRepositoryInterface $events,
        private readonly TodoRepositoryInterface $todos,
        private readonly RecurrenceService $recurrence,
        private readonly ConflictService $conflicts,
    ) {}

    public function window(User $user, CarbonImmutable $from, CarbonImmutable $to): CalendarWindow
    {
        $maxDays = (int) config('noteit.calendar_max_days', 366);

        if ($to->getTimestamp() - $from->getTimestamp() > $maxDays * 86400) {
            throw ValidationException::withMessages(['to' => ["The date range may not be longer than {$maxDays} days."]]);
        }

        $occurrences = $this->occurrences($user, $from, $to);

        return new CalendarWindow(
            $from,
            $to,
            $occurrences,
            $this->todos->dueBetweenForUser($user, $from, $to),
            $this->findConflicts($occurrences),
        );
    }

    /**
     * Every occurrence in [from, to), in start order. Pass null for every user's events.
     *
     * @return list<Occurrence>
     */
    public function occurrences(?User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $occurrences = [];

        foreach ($this->events->candidatesForWindow($user, $from, $to) as $event) {
            $expanded = $this->recurrence->expand(
                $event->starts_at,
                $event->ends_at,
                $event->recurrence,
                $event->recurrence_interval,
                $event->recurrence_until,
                $from,
                $to,
            );

            foreach ($expanded as $slot) {
                $occurrences[] = Occurrence::of($event->id, $event->user_id, $event->title, $slot['start'], $slot['end'], $event->isRecurring(), $event->color, (bool) $event->all_day, $event->location, $event->reminder_minutes);
            }
        }

        usort($occurrences, fn (Occurrence $a, Occurrence $b) => [$a->start, $a->eventId] <=> [$b->start, $b->eventId]);

        return $occurrences;
    }

    /**
     * @param  list<Occurrence>  $occurrences
     * @return list<array{first: Occurrence, second: Occurrence}>
     */
    private function findConflicts(array $occurrences): array
    {
        // ConflictService works on plain arrays (so it stays framework-free); keep a handle to each DTO.
        // All-day events (a holiday, a trip) sit alongside the day's plans, so they never clash.
        $timed = array_filter($occurrences, fn (Occurrence $o) => ! $o->allDay);
        $input = array_map(fn (Occurrence $o, int $i) => [
            'event_id' => $o->eventId,
            'title' => $o->title,
            'start' => $o->start,
            'end' => $o->end,
            'index' => $i,
        ], $timed, array_keys($timed));

        return array_map(fn (array $pair) => [
            'first' => $occurrences[$pair['first']['index']],
            'second' => $occurrences[$pair['second']['index']],
        ], $this->conflicts->findConflicts($input));
    }
}
