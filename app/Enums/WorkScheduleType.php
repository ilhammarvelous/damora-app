<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum WorkScheduleType: string
{
    use HasOptions;

    case OFFICE = 'office';
    case SHIFT = 'shift';

    public function label(): string
    {
        return match ($this) {
            self::OFFICE => 'Office',
            self::SHIFT => 'Shift',
        };
    }
}
