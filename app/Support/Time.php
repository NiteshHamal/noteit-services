<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Small helper: every date-time received from a client is converted to UTC before it is stored,
 * so the database never mixes time zones. Clients convert back to local time for display.
 */
final class Time
{
    public static function toUtc(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->utc();
    }

    public static function toDate(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->toDateString();
    }
}
