<?php

namespace App\Services\Schedule;

use App\Support\WorkTime;

final class ScheduleCell
{
    private const REASONS = [
        'holiday' => 'Libur Nasional',
        'non_work_day' => 'Libur Reguler',
        'shift_off' => 'Libur (Off)',
        'no_schedule' => 'Belum Dijadwalkan',
        'not_employed' => 'Belum atau Tidak Lagi Bekerja',
    ];

    /** @return array<string, mixed> */
    public static function from(ResolvedShift $resolved, string $date): array
    {
        $detail = $resolved->day?->toDetail();

        if ($detail !== null) {
            $detail['work_label'] = WorkTime::format((int) $detail['work_minutes']);
        }

        return [
            'date' => $date,
            'status' => $resolved->status,           // shift | day_off | none
            'source' => $resolved->source,           // office | shift | null
            'reason' => $resolved->reason,
            'reason_label' => $resolved->reason === null ? null : (self::REASONS[$resolved->reason] ?? null),
            'holiday' => $resolved->holidayName,
            'schedule_id' => $resolved->scheduleId(),
            'schedule_name' => $resolved->schedule?->name,
            'detail' => $detail,                     // jam masuk, pulang, istirahat, batas presensi (hanya saat bekerja)
        ];
    }
}
