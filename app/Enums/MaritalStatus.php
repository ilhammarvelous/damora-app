<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum MaritalStatus: string
{
    use HasOptions;

    case SINGLE = 'belum_menikah';
    case MARRIED = 'menikah';
    case WIDOWED = 'janda';
    case WIDOWER = 'duda';

    public function label(): string
    {
        return match ($this) {
            self::SINGLE => 'Belum menikah',
            self::MARRIED => 'Menikah',
            self::WIDOWED => 'Janda',
            self::WIDOWER => 'Duda',
        };
    }
}
