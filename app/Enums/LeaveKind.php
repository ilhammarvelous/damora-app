<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LeaveKind: string
{
    use HasOptions;

    case CUTI = 'cuti';
    case IZIN = 'izin';

    public function label(): string
    {
        return match ($this) {
            self::CUTI => 'Cuti',
            self::IZIN => 'Izin',
        };
    }
}
