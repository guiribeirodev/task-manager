<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class Recurrence
{
    public static function matches(
        string $period,
        ?array $days,
        CarbonImmutable $date,
        CarbonImmutable $base,
        bool $habit = false,
    ): bool {
        return match ($period) {
            'daily' => true,
            'weekly' => $days
                ? in_array($date->dayOfWeekIso - 1, $days, true)
                : ($habit || $date->dayOfWeekIso === $base->dayOfWeekIso),
            'monthly' => self::matchesMonthDay($days ?: [$base->day], $date),
            'none' => $habit && $date->isSameDay($base),
        };
    }

    private static function matchesMonthDay(array $days, CarbonImmutable $date): bool
    {
        foreach ($days as $day) {
            if ($date->day === min($day, $date->daysInMonth)) {
                return true;
            }
        }

        return false;
    }

    public static function next(string $period, ?array $days, CarbonImmutable $base): CarbonImmutable
    {
        if ($period !== 'monthly') {
            $weekday = $base->dayOfWeekIso - 1;
            $delta = match ($period) {
                'daily' => 1,
                'weekly' => $days ? min(array_map(fn ($day) => ($day - $weekday + 6) % 7 + 1, $days)) : 7,
                'none' => 0,
            };

            return $base->addDays($delta);
        }

        $days = $days ?: [$base->day];
        sort($days);
        foreach ($days as $day) {
            if ($day > $base->day) {
                return $base->day(min($day, $base->daysInMonth));
            }
        }
        $nextMonth = $base->day(1)->addMonth();

        return $nextMonth->day(min($days[0], $nextMonth->daysInMonth));
    }
}
