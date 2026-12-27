<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceAdjustment;
use App\Enums\AttendanceStatus;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class AttendanceCalculator
{
    public const MAX_MINUTES = 1440; // satu kehadiran paling lama 24 jam

    /**
     * Waktu hadir dan pulang (waktu lokal perusahaan, Y-m-d\TH:i) menjadi instan.
     *
     * @return array{0: CarbonImmutable, 1: ?CarbonImmutable}
     *
     * @throws ValidationException
     */
    public function parse(string $clockIn, ?string $clockOut, string $timezone): array
    {
        $in = CompanyTime::parse($clockIn, $timezone);

        if ($in === null || $in->year < 2000 || $in->year > 2099) {
            throw ValidationException::withMessages(['clock_in_at' => 'Waktu hadir tidak valid.']);
        }

        $out = null;

        if (filled($clockOut)) {
            $out = CompanyTime::parse((string) $clockOut, $timezone);

            if ($out === null || $out->year < 2000 || $out->year > 2099) {
                throw ValidationException::withMessages(['clock_out_at' => 'Waktu pulang tidak valid.']);
            }

            if ($out <= $in) {
                throw ValidationException::withMessages(['clock_out_at' => 'Waktu pulang harus setelah waktu hadir.']);
            }

            if ($in->diffInMinutes($out) > self::MAX_MINUTES) {
                throw ValidationException::withMessages(['clock_out_at' => 'Durasi kehadiran maksimal 24 jam.']);
            }
        }

        return [$in, $out];
    }

    /**
     * Kolom ringkasan attendance_days. Dispensasi menghapus terlambat dan pulang cepat.
     *
     * @return array<string, mixed>
     */
    public function summarize(
        ?CarbonInterface $scheduledStart,
        ?CarbonInterface $scheduledEnd,
        int $toleranceMinutes,
        CarbonInterface $clockIn,
        ?CarbonInterface $clockOut,
        AttendanceAdjustment $adjustment,
    ): array {
        $late = 0;
        $early = 0;

        if ($adjustment === AttendanceAdjustment::NORMAL) {
            if ($scheduledStart !== null) {
                $lateness = max(0, (int) floor($scheduledStart->diffInMinutes($clockIn, false)));
                $late = $lateness > $toleranceMinutes ? $lateness : 0; // selisih dihitung dari jam mulai
            }

            if ($scheduledEnd !== null && $clockOut !== null) {
                $early = max(0, (int) floor($clockOut->diffInMinutes($scheduledEnd, false)));
            }
        }

        return [
            'status' => AttendanceStatus::from($late > 0 ? 'terlambat' : 'tepat_waktu'),
            'late_minutes' => $late,
            'early_leave_minutes' => $early,
            'work_minutes' => $clockOut === null ? null : max(0, (int) floor($clockIn->diffInMinutes($clockOut, false))),
            'adjustment' => $adjustment,
        ];
    }
}
