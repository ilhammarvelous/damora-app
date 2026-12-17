<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PayMethod: string
{
    use HasOptions;

    case HOURLY = 'per_jam';
    case DAILY = 'harian';
    case WEEKLY = 'mingguan';
    case MONTHLY = 'bulanan';

    public function label(): string
    {
        return match ($this) {
            self::HOURLY => 'Per jam',
            self::DAILY => 'Harian',
            self::WEEKLY => 'Mingguan',
            self::MONTHLY => 'Bulanan',
        };
    }

    // Satuan yang dikalikan dengan base_rate
    public function unitLabel(): string
    {
        return match ($this) {
            self::HOURLY => 'jam',
            self::DAILY => 'hari',
            self::WEEKLY => 'minggu',
            self::MONTHLY => 'bulan',
        };
    }
}
