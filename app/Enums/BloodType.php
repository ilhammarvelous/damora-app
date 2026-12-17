<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum BloodType: string
{
    use HasOptions;

    case A = 'A';
    case B = 'B';
    case AB = 'AB';
    case O = 'O';

    public function label(): string
    {
        return $this->value;
    }
}
