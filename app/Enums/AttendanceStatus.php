<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttendanceStatus: string
{
    use HasOptions;

    case ON_TIME = 'tepat_waktu';
    case LATE = 'terlambat';
    case ABSENT = 'alpa';
    case INCOMPLETE = 'belum_lengkap';
    case HOLIDAY = 'libur';
    case LEAVE = 'izin';

    public function label(): string
    {
        return match ($this) {
            self::ON_TIME => 'Tepat waktu',
            self::LATE => 'Terlambat',
            self::ABSENT => 'Alpa',
            self::INCOMPLETE => 'Belum lengkap',
            self::HOLIDAY => 'Libur',
            self::LEAVE => 'Izin',
        };
    }
}
