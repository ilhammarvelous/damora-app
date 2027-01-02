<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDay;
use App\Models\AttendanceLog;
use App\Models\WorkSchedule;
use App\Models\OvertimeRecord;
use App\Models\LeaveRequest;
use App\Services\Schedule\ResolvedShift;
use Carbon\CarbonImmutable;
use App\Support\DeviceInfo;

final class AttendancePresenter
{
    public const LABELS = [
        'hadir' => 'Hadir',
        'pulang_cepat' => 'Pulang Cepat',
        'izin' => 'Izin',
        'alpa' => 'Alpa',
        'belum_presensi' => 'Belum Presensi',
        'libur' => 'Libur',
    ];

    /** Status satu hari; null bila karyawan belum bekerja atau sudah berhenti pada tanggal itu */
    public static function status(?AttendanceDay $day, ResolvedShift $resolved, string $date, string $today): ?string
    {
        if ($day !== null && $day->clock_in_at !== null) {
            return $day->early_leave_minutes > 0 ? 'pulang_cepat' : 'hadir';
        }

        if ($day !== null && $day->isLeave()) {
            return 'izin';
        }

        if ($resolved->status === ResolvedShift::NONE && $resolved->reason === 'not_employed') {
            return null;
        }

        if ($resolved->isWorking()) {
            return $date < $today ? 'alpa' : 'belum_presensi';
        }

        return 'libur';
    }

    // Kode satu kotak pada rekap mingguan
    public static function recapKey(?string $status, ?AttendanceDay $day): ?string
    {
        return match ($status) {
            'hadir', 'pulang_cepat' => $day?->clock_out_at === null ? 'tanpa_pulang' : 'lengkap',
            'alpa' => 'tidak_hadir',
            'izin' => 'izin',
            'belum_presensi' => 'belum',
            'libur' => 'libur',
            default => null,
        };
    }

    /** @return array<string, mixed>|null */
    public static function schedule(ResolvedShift $resolved, ?WorkSchedule $fallback = null): ?array
    {
        $schedule = $resolved->schedule ?? $fallback;

        if ($schedule === null) {
            return null;
        }

        return [
            'name' => $schedule->name,
            'type' => $schedule->type->value,
            'start_time' => $resolved->day?->hm('start_time'),
            'end_time' => $resolved->day?->hm('end_time'),
            'is_working' => $resolved->isWorking(),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function log(?AttendanceLog $log, string $timezone): ?array
    {
        if ($log === null) {
            return null;
        }

        $at = $log->occurred_at->toImmutable()->setTimezone($timezone);

        return [
            'time' => $at->format('H:i'),
            'at' => $at->format('Y-m-d\TH:i'),
            'platform' => DeviceInfo::platform($log->device_info),
            'platform_label' => DeviceInfo::platformLabel($log->device_info),
            'device' => DeviceInfo::summary($log->device_info),
            'has_photo' => $log->photo_file_id !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function overtime(OvertimeRecord $record, string $timezone): array
    {
        return [
            'id' => $record->id,
            'start_time' => $record->starts_at->toImmutable()->setTimezone($timezone)->format('H:i'),
            'end_time' => $record->ends_at->toImmutable()->setTimezone($timezone)->format('H:i'),
            'duration_minutes' => $record->duration_minutes,
        ];
    }

    /** Batas UTC untuk rentang tanggal lokal (Y-m-d) inklusif, dipakai menyaring kolom waktu */
    public static function bounds(string $from, string $to, string $timezone): array
    {
        return [
            CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone)->utc(),
            CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone)->addDay()->utc(),
        ];
    }

    /** @return array<string, mixed>|null jenis absensi, periode, dan catatan pengajuan untuk hari izin atau cuti */
    public static function leave(?LeaveRequest $leave): ?array
    {
        if ($leave === null) {
            return null;
        }

        return [
            'kind' => $leave->kind->value,
            'kind_label' => $leave->kind->label(),
            'absence_label' => $leave->absence_label,
            'start_date' => $leave->start_date->toDateString(),
            'end_date' => $leave->end_date->toDateString(),
            'reason' => $leave->reason,
        ];
    }
}
