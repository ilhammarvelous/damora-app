<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttendanceAdjustment: string
{
    use HasOptions;

    case NORMAL = 'normal';
    case EXCUSED = 'dispensasi';

    public function label(): string
    {
        return match ($this) {
            self::NORMAL => 'Normal',
            self::EXCUSED => 'Dispensasi',
        };
    }
}
