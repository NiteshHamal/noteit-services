<?php

namespace App\DataTransferObjects;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * One concrete occurrence of a (possibly recurring) event inside a time window.
 */
final readonly class Occurrence
{
    public function __construct(
        public int $eventId,
        public int $userId,
        public string $title,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public bool $isRecurring,
        public ?string $color = null,
    ) {}

    public static function of(int $eventId, int $userId, string $title, DateTimeInterface $start, DateTimeInterface $end, bool $isRecurring, ?string $color = null): self
    {
        return new self($eventId, $userId, $title, CarbonImmutable::instance($start)->utc(), CarbonImmutable::instance($end)->utc(), $isRecurring, $color);
    }

    /** @return array{event_id: int, title: string, start: string, end: string, is_recurring: bool, color: ?string} */
    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'title' => $this->title,
            'start' => $this->start->format(DATE_ATOM),
            'end' => $this->end->format(DATE_ATOM),
            'is_recurring' => $this->isRecurring,
            'color' => $this->color,
        ];
    }
}
