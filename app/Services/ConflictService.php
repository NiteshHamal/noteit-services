<?php

namespace App\Services;

use DateTimeImmutable;

/**
 * Finds calendar clashes: pairs of occurrences whose time ranges overlap.
 *
 * Sort-and-sweep: occurrences are sorted by start time, then each one is compared only with the
 * occurrences that start before it ends. Cost is O(n log n) for the sort plus the number of
 * clashes found, instead of comparing every pair (O(n^2)).
 */
final class ConflictService
{
    /**
     * @param  list<array{event_id: int, title: string, start: DateTimeImmutable, end: DateTimeImmutable}>  $occurrences
     * @return list<array{first: array, second: array}>
     */
    public function findConflicts(array $occurrences): array
    {
        usort($occurrences, function (array $a, array $b): int {
            return [$a['start'], $a['end']] <=> [$b['start'], $b['end']];
        });

        $conflicts = [];
        $count = count($occurrences);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                // Sorted by start: once a later occurrence starts at/after this one ends, none after it can clash.
                if ($occurrences[$j]['start'] >= $occurrences[$i]['end']) {
                    break;
                }

                // Back-to-back (end == start) is not a clash; neither is an event overlapping itself.
                if ($occurrences[$i]['event_id'] === $occurrences[$j]['event_id']) {
                    continue;
                }

                $conflicts[] = ['first' => $occurrences[$i], 'second' => $occurrences[$j]];
            }
        }

        return $conflicts;
    }
}
