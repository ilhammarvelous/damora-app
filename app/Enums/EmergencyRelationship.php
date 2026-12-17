<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum EmergencyRelationship: string
{
    use HasOptions;

    case FATHER = 'ayah';
    case MOTHER = 'ibu';
    case SIBLING_1 = 'saudara_1';
    case SIBLING_2 = 'saudara_2';
    case FRIEND = 'teman';

    public function label(): string
    {
        return match ($this) {
            self::FATHER => 'Ayah',
            self::MOTHER => 'Ibu',
            self::SIBLING_1 => 'Saudara 1',
            self::SIBLING_2 => 'Saudara 2',
            self::FRIEND => 'Teman',
        };
    }
}
