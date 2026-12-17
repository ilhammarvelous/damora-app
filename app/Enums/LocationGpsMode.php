<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LocationGpsMode: string
{
    use HasOptions;

    case SET_LOCATION = 'atur_lokasi';
    case FLEXIBLE = 'fleksibel';

    public function label(): string
    {
        return match ($this) {
            self::SET_LOCATION => 'Atur Lokasi',
            self::FLEXIBLE => 'Fleksibel',
        };
    }
}
