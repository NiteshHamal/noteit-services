<?php

namespace Tests\Unit;

use App\Services\RecurrenceService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RecurrenceServiceTest extends TestCase
{
    private RecurrenceService $service;

    protected function setUp(): void
    {
        $this->service = new RecurrenceService;
    }

    private function d(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /** @return list<string> start times of the occurrences, e.g. "2026-12-03 09:00" */
    private function starts(array $occurrences): array
    {
        return array_map(fn (array $o) => $o['start']->format('Y-m-d H:i'), $occurrences);
    }

    public function test_single_event_inside_window_is_returned_once(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-05 09:00'), $this->d('2026-12-05 10:00'), 'none', 1, null,
            $this->d('2026-12-01 00:00'), $this->d('2026-12-31 00:00'),
        );

        $this->assertSame(['2026-12-05 09:00'], $this->starts($result));
    }

    public function test_single_event_outside_window_is_not_returned(): void
    {
        $result = $this->service->expand(
            $this->d('2027-02-05 09:00'), $this->d('2027-02-05 10:00'), 'none', 1, null,
            $this->d('2026-12-01 00:00'), $this->d('2026-12-31 00:00'),
        );

        $this->assertSame([], $result);
    }

    public function test_daily_event_is_expanded_across_the_window(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-01 09:00'), $this->d('2026-12-01 10:00'), 'daily', 1, null,
            $this->d('2026-12-03 00:00'), $this->d('2026-12-06 00:00'),
        );

        $this->assertSame(['2026-12-03 09:00', '2026-12-04 09:00', '2026-12-05 09:00'], $this->starts($result));
    }

    public function test_daily_event_with_interval_skips_days(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-01 09:00'), $this->d('2026-12-01 10:00'), 'daily', 2, null,
            $this->d('2026-12-01 00:00'), $this->d('2026-12-08 00:00'),
        );

        $this->assertSame(['2026-12-01 09:00', '2026-12-03 09:00', '2026-12-05 09:00', '2026-12-07 09:00'], $this->starts($result));
    }

    public function test_weekly_event_repeats_on_the_same_weekday(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-07 10:00'), $this->d('2026-12-07 12:00'), 'weekly', 1, null,
            $this->d('2026-12-01 00:00'), $this->d('2027-01-01 00:00'),
        );

        $this->assertSame(['2026-12-07 10:00', '2026-12-14 10:00', '2026-12-21 10:00', '2026-12-28 10:00'], $this->starts($result));
    }

    public function test_monthly_event_is_clamped_to_the_last_day_of_short_months(): void
    {
        $result = $this->service->expand(
            $this->d('2027-01-31 09:00'), $this->d('2027-01-31 10:00'), 'monthly', 1, null,
            $this->d('2027-01-01 00:00'), $this->d('2027-05-01 00:00'),
        );

        $this->assertSame(['2027-01-31 09:00', '2027-02-28 09:00', '2027-03-31 09:00', '2027-04-30 09:00'], $this->starts($result));
    }

    public function test_monthly_event_with_interval_of_three(): void
    {
        $result = $this->service->expand(
            $this->d('2026-01-15 09:00'), $this->d('2026-01-15 10:00'), 'monthly', 3, null,
            $this->d('2026-01-01 00:00'), $this->d('2026-12-31 00:00'),
        );

        $this->assertSame(['2026-01-15 09:00', '2026-04-15 09:00', '2026-07-15 09:00', '2026-10-15 09:00'], $this->starts($result));
    }

    public function test_series_stops_after_the_until_date_inclusive(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-01 09:00'), $this->d('2026-12-01 10:00'), 'daily', 1, $this->d('2026-12-03 00:00'),
            $this->d('2026-12-01 00:00'), $this->d('2026-12-31 00:00'),
        );

        $this->assertSame(['2026-12-01 09:00', '2026-12-02 09:00', '2026-12-03 09:00'], $this->starts($result));
    }

    public function test_old_series_jumps_straight_to_the_window(): void
    {
        // Started in 2020: the result must still be exactly the Mondays inside the window.
        $result = $this->service->expand(
            $this->d('2020-01-06 09:00'), $this->d('2020-01-06 10:00'), 'weekly', 1, null,
            $this->d('2026-12-01 00:00'), $this->d('2026-12-15 00:00'),
        );

        $this->assertSame(['2026-12-07 09:00', '2026-12-14 09:00'], $this->starts($result));
    }

    public function test_occurrence_that_started_before_the_window_but_ends_inside_it_is_included(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-01 23:00'), $this->d('2026-12-02 01:00'), 'daily', 1, null,
            $this->d('2026-12-02 00:00'), $this->d('2026-12-02 12:00'),
        );

        $this->assertSame(['2026-12-01 23:00'], $this->starts($result));
    }

    public function test_duration_is_preserved_for_every_occurrence(): void
    {
        $result = $this->service->expand(
            $this->d('2026-12-01 09:00'), $this->d('2026-12-01 11:30'), 'daily', 1, null,
            $this->d('2026-12-04 00:00'), $this->d('2026-12-05 00:00'),
        );

        $this->assertCount(1, $result);
        $this->assertSame('2026-12-04 11:30', $result[0]['end']->format('Y-m-d H:i'));
    }

    public function test_number_of_occurrences_is_capped(): void
    {
        $result = $this->service->expand(
            $this->d('2026-01-01 09:00'), $this->d('2026-01-01 10:00'), 'daily', 1, null,
            $this->d('2026-01-01 00:00'), $this->d('2030-01-01 00:00'),
        );

        $this->assertCount(RecurrenceService::MAX_OCCURRENCES, $result);
    }

    public function test_unknown_frequency_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->expand(
            $this->d('2026-12-01 09:00'), $this->d('2026-12-01 10:00'), 'yearly', 1, null,
            $this->d('2026-12-01 00:00'), $this->d('2026-12-31 00:00'),
        );
    }
}
