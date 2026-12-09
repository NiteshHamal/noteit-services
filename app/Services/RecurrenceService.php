<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Expands a (possibly recurring) event into the concrete occurrences that fall inside a time window.
 *
 * Only the first occurrence is stored in the database; later occurrences are calculated on demand.
 * The service is plain PHP (no framework classes) so it can be unit-tested in isolation.
 */
final class RecurrenceService
{
    public const FREQUENCIES = ['none', 'daily', 'weekly', 'monthly'];

    /** Safety cap so a bad request can never generate an unbounded list. */
    public const MAX_OCCURRENCES = 500;

    /**
     * @return list<array{start: DateTimeImmutable, end: DateTimeImmutable}>
     *                                                                       Occurrences that overlap the half-open window [windowStart, windowEnd), in start order.
     */
    public function expand(
        DateTimeInterface $start,
        DateTimeInterface $end,
        string $frequency,
        int $interval,
        ?DateTimeInterface $until,
        DateTimeInterface $windowStart,
        DateTimeInterface $windowEnd,
    ): array {
        if (! in_array($frequency, self::FREQUENCIES, true)) {
            throw new InvalidArgumentException("Unknown recurrence frequency [{$frequency}].");
        }

        $start = DateTimeImmutable::createFromInterface($start);
        $end = DateTimeImmutable::createFromInterface($end);
        $windowStart = DateTimeImmutable::createFromInterface($windowStart);
        $windowEnd = DateTimeImmutable::createFromInterface($windowEnd);

        $duration = max(0, $end->getTimestamp() - $start->getTimestamp());

        // Single (non-recurring) event: one overlap test.
        if ($frequency === 'none') {
            return $this->overlaps($start, $end, $windowStart, $windowEnd)
                ? [['start' => $start, 'end' => $end]]
                : [];
        }

        $interval = max(1, $interval);

        // "until" is a date; the last allowed occurrence may start any time on that day.
        $untilLimit = $until !== null
            ? DateTimeImmutable::createFromInterface($until)->setTime(23, 59, 59)
            : null;

        // Skip straight to the first occurrence that could reach the window instead of
        // stepping from the original start date (matters for events created years ago).
        $index = $this->firstCandidateIndex($start, $frequency, $interval, $windowStart->modify("-{$duration} seconds"));

        $occurrences = [];

        while (count($occurrences) < self::MAX_OCCURRENCES) {
            $occStart = $this->occurrenceStart($start, $frequency, $interval, $index);

            if ($untilLimit !== null && $occStart > $untilLimit) {
                break;
            }
            if ($occStart >= $windowEnd) {
                break;
            }

            $occEnd = $occStart->setTimestamp($occStart->getTimestamp() + $duration);

            if ($occEnd > $windowStart) {
                $occurrences[] = ['start' => $occStart, 'end' => $occEnd];
            }

            $index++;
        }

        return $occurrences;
    }

    private function overlaps(
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        DateTimeImmutable $windowStart,
        DateTimeImmutable $windowEnd,
    ): bool {
        return $start < $windowEnd && $end > $windowStart;
    }

    /**
     * Start of the n-th occurrence (n = 0 is the original event).
     * Monthly events keep the original day-of-month and are clamped to the last day of shorter months
     * (a series starting on 31 January falls on 28/29 February, then 31 March again).
     */
    private function occurrenceStart(DateTimeImmutable $start, string $frequency, int $interval, int $n): DateTimeImmutable
    {
        return match ($frequency) {
            'daily' => $start->modify('+'.($n * $interval).' days'),
            'weekly' => $start->modify('+'.($n * $interval * 7).' days'),
            'monthly' => $this->addMonthsClamped($start, $n * $interval),
        };
    }

    private function addMonthsClamped(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $totalMonths = ((int) $date->format('n') - 1) + $months;
        $year = (int) $date->format('Y') + intdiv($totalMonths, 12);
        $month = $totalMonths % 12 + 1;

        $daysInMonth = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');
        $day = min((int) $date->format('j'), $daysInMonth);

        return $date->setDate($year, $month, $day);
    }

    /**
     * Index of an occurrence at or just before $lowerBound, so the main loop can start close to the window.
     * Deliberately under-estimates by one step; the loop discards occurrences that do not reach the window.
     */
    private function firstCandidateIndex(DateTimeImmutable $start, string $frequency, int $interval, DateTimeImmutable $lowerBound): int
    {
        if ($lowerBound <= $start) {
            return 0;
        }

        if ($frequency === 'monthly') {
            $monthsBetween = ((int) $lowerBound->format('Y') - (int) $start->format('Y')) * 12
                + ((int) $lowerBound->format('n') - (int) $start->format('n'));

            return max(0, intdiv($monthsBetween, $interval) - 1);
        }

        $stepSeconds = ($frequency === 'daily' ? 86400 : 7 * 86400) * $interval;
        $elapsed = $lowerBound->getTimestamp() - $start->getTimestamp();

        return max(0, intdiv($elapsed, $stepSeconds) - 1);
    }
}
