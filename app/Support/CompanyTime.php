<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

final class CompanyTime
{
    // Format isian datetime-local pada formulir: 2026-12-02T08:00
    public const INPUT_FORMAT = 'Y-m-d\TH:i';

    /**
     * Waktu lokal perusahaan menjadi objek waktu. Mengembalikan null bila format salah
     * atau tanggalnya tidak ada (contoh 2026-02-31).
     */
    public static function parse(string $value, string $timezone): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!'.self::INPUT_FORMAT, $value, $timezone);
        } catch (Throwable) {
            return null;
        }

        // Tanggal yang meluap (31 Februari menjadi 3 Maret) ditolak
        return $parsed->format(self::INPUT_FORMAT) === $value ? $parsed : null;
    }

    public static function format(CarbonInterface $at, string $timezone): string
    {
        return $at->toImmutable()->setTimezone($timezone)->format(self::INPUT_FORMAT);
    }

    // Tanggal hari ini (Y-m-d) menurut zona waktu perusahaan
    public static function today(string $timezone): string
    {
        return CarbonImmutable::now($timezone)->toDateString();
    }
}
