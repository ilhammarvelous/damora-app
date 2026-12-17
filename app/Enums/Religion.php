<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Religion: string
{
    use HasOptions;

    case ISLAM = 'islam';
    case CHRISTIAN = 'kristen';
    case CATHOLIC = 'katolik';
    case HINDU = 'hindu';
    case BUDDHIST = 'buddha';
    case CONFUCIAN = 'konghucu';

    public function label(): string
    {
        return match ($this) {
            self::ISLAM => 'Islam',
            self::CHRISTIAN => 'Kristen',
            self::CATHOLIC => 'Katolik',
            self::HINDU => 'Hindu',
            self::BUDDHIST => 'Buddha',
            self::CONFUCIAN => 'Konghucu',
        };
    }
}
