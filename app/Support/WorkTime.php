<?php

namespace App\Support;

final class WorkTime
{
    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }

    // Durasi dari mulai ke selesai; selesai yang lebih awal dari mulai berarti keesokan harinya
    public static function span(string $start, string $end): int
    {
        $s = self::minutes($start);
        $e = self::minutes($end);

        return $e > $s ? $e - $s : $e + 1440 - $s;
    }

    public static function crossesMidnight(string $start, string $end): bool
    {
        return self::minutes($end) < self::minutes($start);
    }

    // Menit sejak jam mulai
    public static function offset(string $start, string $time): int
    {
        $diff = self::minutes($time) - self::minutes($start);

        return $diff < 0 ? $diff + 1440 : $diff;
    }

    public static function breakFits(string $start, string $end, string $breakStart, string $breakEnd): bool
    {
        $from = self::offset($start, $breakStart);
        $to = self::offset($start, $breakEnd);

        return $to > $from && $to <= self::span($start, $end);
    }

    public static function workMinutes(string $start, string $end, ?string $breakStart, ?string $breakEnd): int
    {
        $break = ($breakStart !== null && $breakEnd !== null)
            ? self::offset($start, $breakEnd) - self::offset($start, $breakStart)
            : 0;

        return self::span($start, $end) - $break;
    }

    // 420 menjadi "7j 0m"
    public static function format(int $minutes): string
    {
        return intdiv($minutes, 60).'j '.($minutes % 60).'m';
    }

    // 240 menjadi "4 Jam 0 Menit"
    public static function long(int $minutes): string
    {
        return intdiv($minutes, 60).' Jam '.($minutes % 60).' Menit';
    }
}
