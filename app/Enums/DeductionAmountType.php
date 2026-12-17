<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DeductionAmountType: string
{
    use HasOptions;

    case FIXED = 'tetap';
    case PERCENT_DAILY_WAGE = 'persen_upah_harian';

    public function label(): string
    {
        return match ($this) {
            self::FIXED => 'Nominal tetap',
            self::PERCENT_DAILY_WAGE => 'Persen dari upah harian',
        };
    }
}
