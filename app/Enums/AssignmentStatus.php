<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AssignmentStatus: string
{
    use HasOptions;

    case DRAFT = 'draf';
    case ASSIGNED = 'ditugaskan';
    case IN_PROGRESS = 'berjalan';
    case COMPLETED = 'selesai';
    case CANCELLED = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draf',
            self::ASSIGNED => 'Ditugaskan',
            self::IN_PROGRESS => 'Berjalan',
            self::COMPLETED => 'Selesai',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    // Masih bisa berjalan: belum selesai dan belum dibatalkan
    public function isOpen(): bool
    {
        return in_array($this, [self::DRAFT, self::ASSIGNED, self::IN_PROGRESS], true);
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::DRAFT->value, self::ASSIGNED->value, self::IN_PROGRESS->value];
    }
}
