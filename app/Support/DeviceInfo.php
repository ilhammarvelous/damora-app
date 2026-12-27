<?php

namespace App\Support;

final class DeviceInfo
{
    // Aplikasi mobile Damora memperkenalkan diri lewat User-Agent, contoh: "DamoraMobile/1.0 (Android 14; Pixel 7)"
    public const MOBILE_APP_PREFIX = 'DamoraMobile/';

    // Bebas karakter kontrol dan muat di kolom (255)
    public static function normalize(?string $userAgent): ?string
    {
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $userAgent));

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    // mobile = aplikasi mobile karyawan, website = peramban, null = tidak diketahui
    public static function platform(?string $deviceInfo): ?string
    {
        if ($deviceInfo === null || $deviceInfo === '') {
            return null;
        }

        return str_starts_with($deviceInfo, self::MOBILE_APP_PREFIX) ? 'mobile' : 'website';
    }

    public static function platformLabel(?string $deviceInfo): string
    {
        return match (self::platform($deviceInfo)) {
            'mobile' => 'Mobile',
            'website' => 'Website',
            default => '-',
        };
    }

    // Ringkasan untuk ditampilkan, contoh "Android 14; Pixel 7" atau "Chrome • Windows"
    public static function summary(?string $deviceInfo): ?string
    {
        if ($deviceInfo === null || $deviceInfo === '') {
            return null;
        }

        if (self::platform($deviceInfo) === 'mobile') {
            return preg_match('/\(([^)]*)\)/', $deviceInfo, $match) ? trim($match[1]) : null;
        }

        $browser = match (true) {
            str_contains($deviceInfo, 'Edg/') => 'Edge',
            str_contains($deviceInfo, 'OPR/') => 'Opera',
            str_contains($deviceInfo, 'Firefox/') => 'Firefox',
            str_contains($deviceInfo, 'Chrome/') => 'Chrome',
            str_contains($deviceInfo, 'Safari/') => 'Safari',
            default => null,
        };

        $os = match (true) {
            str_contains($deviceInfo, 'Windows') => 'Windows',
            str_contains($deviceInfo, 'Android') => 'Android',
            str_contains($deviceInfo, 'iPhone'), str_contains($deviceInfo, 'iPad') => 'iOS',
            str_contains($deviceInfo, 'Mac OS X') => 'macOS',
            str_contains($deviceInfo, 'Linux') => 'Linux',
            default => null,
        };

        return implode(' • ', array_filter([$browser, $os])) ?: null;
    }
}
