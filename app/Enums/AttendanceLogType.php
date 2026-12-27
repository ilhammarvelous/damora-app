<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttendanceLogType: string
{
    use HasOptions;

    case CHECK_IN = 'masuk';
    case CHECK_OUT = 'pulang';

    public function label(): string
    {
        return match ($this) {
            self::CHECK_IN => 'Masuk',
            self::CHECK_OUT => 'Pulang',
        };
    }
}
