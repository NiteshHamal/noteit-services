<?php

namespace App\DataTransferObjects;

use App\Models\Todo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Everything the calendar shows for one window: expanded occurrences, due to-dos and clashes.
 */
final readonly class CalendarWindow
{
    /**
     * @param  list<Occurrence>  $occurrences  in start order
     * @param  Collection<int, Todo>  $todos
     * @param  list<array{first: Occurrence, second: Occurrence}>  $conflicts
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public array $occurrences,
        public Collection $todos,
        public array $conflicts,
    ) {}
}
