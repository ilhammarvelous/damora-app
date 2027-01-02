<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LeaveRequestStatus: string
{
    use HasOptions;

    case PENDING = 'menunggu';
    case APPROVED = 'disetujui';
    case REJECTED = 'ditolak';
    case CANCELLED = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Diajukan',
            self::APPROVED => 'Disetujui',
            self::REJECTED => 'Ditolak',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    /** @return list<string> status yang masih berlaku (menahan tanggal) */
    public static function activeValues(): array
    {
        return [self::PENDING->value, self::APPROVED->value];
    }
}
