<?php

namespace Tests\Unit;

use App\Services\ConflictService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class ConflictServiceTest extends TestCase
{
    private ConflictService $service;

    protected function setUp(): void
    {
        $this->service = new ConflictService;
    }

    private function occurrence(int $eventId, string $title, string $start, string $end): array
    {
        return [
            'event_id' => $eventId,
            'title' => $title,
            'start' => new DateTimeImmutable($start, new DateTimeZone('UTC')),
            'end' => new DateTimeImmutable($end, new DateTimeZone('UTC')),
        ];
    }

    /** @return list<string> e.g. ["A|B"] */
    private function pairs(array $conflicts): array
    {
        return array_map(fn (array $c) => $c['first']['title'].'|'.$c['second']['title'], $conflicts);
    }

    public function test_no_occurrences_means_no_conflicts(): void
    {
        $this->assertSame([], $this->service->findConflicts([]));
    }

    public function test_overlapping_events_are_reported(): void
    {
        $result = $this->service->findConflicts([
            $this->occurrence(1, 'Lecture', '2026-12-07 10:00', '2026-12-07 12:00'),
            $this->occurrence(2, 'Meeting', '2026-12-07 11:00', '2026-12-07 12:30'),
        ]);

        $this->assertSame(['Lecture|Meeting'], $this->pairs($result));
    }

    public function test_back_to_back_events_do_not_clash(): void
    {
        $result = $this->service->findConflicts([
            $this->occurrence(1, 'A', '2026-12-07 10:00', '2026-12-07 11:00'),
            $this->occurrence(2, 'B', '2026-12-07 11:00', '2026-12-07 12:00'),
        ]);

        $this->assertSame([], $result);
    }

    public function test_separate_days_do_not_clash(): void
    {
        $result = $this->service->findConflicts([
            $this->occurrence(1, 'A', '2026-12-07 10:00', '2026-12-07 11:00'),
            $this->occurrence(2, 'B', '2026-12-08 10:00', '2026-12-08 11:00'),
        ]);

        $this->assertSame([], $result);
    }

    public function test_chain_of_overlaps_reports_each_clashing_pair_once(): void
    {
        // A 09-12 overlaps B 10-11 and C 11-13; B and C only touch, so they do not clash.
        $result = $this->service->findConflicts([
            $this->occurrence(1, 'A', '2026-12-07 09:00', '2026-12-07 12:00'),
            $this->occurrence(2, 'B', '2026-12-07 10:00', '2026-12-07 11:00'),
            $this->occurrence(3, 'C', '2026-12-07 11:00', '2026-12-07 13:00'),
        ]);

        $this->assertSame(['A|B', 'A|C'], $this->pairs($result));
    }

    public function test_input_order_does_not_matter(): void
    {
        $result = $this->service->findConflicts([
            $this->occurrence(2, 'Meeting', '2026-12-07 11:00', '2026-12-07 12:30'),
            $this->occurrence(3, 'Later', '2026-12-09 09:00', '2026-12-09 10:00'),
            $this->occurrence(1, 'Lecture', '2026-12-07 10:00', '2026-12-07 12:00'),
        ]);

        $this->assertSame(['Lecture|Meeting'], $this->pairs($result));
    }

    public function test_occurrences_of_the_same_event_are_never_a_conflict(): void
    {
        // e.g. an event longer than its repeat interval would overlap itself
        $result = $this->service->findConflicts([
            $this->occurrence(1, 'Long', '2026-12-07 09:00', '2026-12-08 12:00'),
            $this->occurrence(1, 'Long', '2026-12-08 09:00', '2026-12-09 12:00'),
        ]);

        $this->assertSame([], $result);
    }
}
