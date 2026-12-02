<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AssignmentEmployeeStatus: string
{
    use HasOptions;

    case ASSIGNED = 'ditugaskan';
    case ARRIVED = 'tiba';
    case COMPLETED = 'selesai';
    case MISSED = 'terlewat';

    public function label(): string
    {
        return match ($this) {
            self::ASSIGNED => 'Ditugaskan',
            self::ARRIVED => 'Sudah tiba',
            self::COMPLETED => 'Selesai',
            self::MISSED => 'Terlewat',
        };
    }

    // Sales sudah absen di lokasi tugas
    public function hasAttended(): bool
    {
        return in_array($this, [self::ARRIVED, self::COMPLETED], true);
    }
}
