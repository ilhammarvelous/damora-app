<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LeaveEventAction: string
{
    use HasOptions;

    case SUBMIT = 'submit';
    case UPDATED = 'updated';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::SUBMIT => 'Submit',
            self::UPDATED => 'Diubah',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            self::CANCELLED => 'Dibatalkan',
        };
    }
}
