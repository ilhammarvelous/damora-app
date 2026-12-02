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
            self::PENDING => 'Menunggu',
            self::APPROVED => 'Disetujui',
            self::REJECTED => 'Ditolak',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    // Masih memakai tanggalnya: menunggu keputusan atau sudah disetujui
    public function isActive(): bool
    {
        return in_array($this, [self::PENDING, self::APPROVED], true);
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return [self::PENDING->value, self::APPROVED->value];
    }
}
