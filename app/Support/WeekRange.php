<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonImmutable;

final class WeekRange
{
    // Senin dari minggu yang memuat tanggal itu; tanggal tidak valid atau di luar 2000 sampai 2099 diganti hari ini
    public static function monday(mixed $value, string $today): CarbonImmutable
    {
        $date = null;

        if (is_string($value)) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value);
            } catch (\Throwable) {
                $parsed = null;
            }

            $date = $parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $value && $parsed->year >= 2000 && $parsed->year <= 2099 ? $parsed : null;
        }

        return ($date ?? CarbonImmutable::parse($today))->startOfWeek(CarbonImmutable::MONDAY);
    }

    /** @return list<array{date: string, day: int, weekday: int, holiday: string|null}> */
    public static function days(CarbonImmutable $monday): array
    {
        $holidays = Holiday::query()
            ->whereBetween('holiday_date', [$monday->toDateString(), $monday->addDays(6)->toDateString()])
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => $holiday->name]);

        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $monday->addDays($i);
            $days[] = [
                'date' => $day->toDateString(),
                'day' => (int) $day->format('j'),
                'weekday' => $day->isoWeekday(),
                'holiday' => $holidays->get($day->toDateString()),
            ];
        }

        return $days;
    }
}
