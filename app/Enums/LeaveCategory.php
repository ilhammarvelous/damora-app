<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LeaveCategory: string
{
    use HasOptions;

    case PERMISSION = 'izin';
    case SICK = 'sakit';
    case ANNUAL = 'cuti';

    public function label(): string
    {
        return match ($this) {
            self::PERMISSION => 'Izin',
            self::SICK => 'Sakit',
            self::ANNUAL => 'Cuti',
        };
    }
}
