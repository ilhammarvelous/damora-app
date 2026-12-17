<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DeductionRuleType: string
{
    use HasOptions;

    case LATE = 'terlambat';
    case EXCESS_LEAVE = 'izin_berlebih';
    case ABSENT = 'alpa';

    public function label(): string
    {
        return match ($this) {
            self::LATE => 'Terlambat',
            self::EXCESS_LEAVE => 'Izin melebihi kuota',
            self::ABSENT => 'Alpa',
        };
    }
}
