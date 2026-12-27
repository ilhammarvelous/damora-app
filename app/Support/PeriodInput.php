<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

final class PeriodInput
{
    // Tanggal Y-m-d yang valid dan wajar (2000 sampai 2099), selain itu null
    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value && $date->year >= 2000 && $date->year <= 2099 ? $date : null;
    }

    /** @return array{0: string, 1: string} rentang Y-m-d; tidak valid atau terlalu panjang kembali ke bulan berjalan */
    public static function resolve(Request $request, CarbonImmutable $today, int $maxDays = 366): array
    {
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to'));

        if ($from === null || $to === null || $to < $from || $from->diffInDays($to) > $maxDays) {
            return [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()];
        }

        return [$from->toDateString(), $to->toDateString()];
    }
}
