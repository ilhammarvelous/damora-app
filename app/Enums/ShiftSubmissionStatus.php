<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ShiftSubmissionStatus: string
{
    use HasOptions;

    case PENDING = 'menunggu';
    case APPROVED = 'disetujui';
    case REJECTED = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pengajuan',
            self::APPROVED => 'Disetujui',
            self::REJECTED => 'Ditolak',
        };
    }
}
