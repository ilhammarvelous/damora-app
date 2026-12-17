<?php

namespace App\Services\Schedule;

use App\Models\WorkSchedule;
use App\Models\WorkScheduleDay;

/**
 * Hasil penentuan jadwal satu karyawan pada satu tanggal.
 *  - status shift   : bekerja dengan $schedule dan jam $day
 *  - status day_off : libur. reason = holiday | non_work_day | shift_off
 *  - status none    : tidak ada jadwal. reason = not_employed | no_schedule
 */
final readonly class ResolvedShift
{
    public const SHIFT = 'shift';
    public const DAY_OFF = 'day_off';
    public const NONE = 'none';

    public const SOURCE_OFFICE = 'office';
    public const SOURCE_SHIFT = 'shift';

    public function __construct(
        public string $status,
        public ?WorkSchedule $schedule = null,
        public ?string $source = null,
        public ?string $reason = null,
        public ?string $holidayName = null,
        public ?WorkScheduleDay $day = null,
    ) {}

    public static function shift(WorkSchedule $schedule, string $source, ?WorkScheduleDay $day): self
    {
        return new self(self::SHIFT, $schedule, $source, day: $day);
    }

    public static function dayOff(string $reason, ?WorkSchedule $schedule = null, ?string $source = null, ?string $holidayName = null): self
    {
        return new self(self::DAY_OFF, $schedule, $source, $reason, $holidayName);
    }

    public static function none(string $reason): self
    {
        return new self(self::NONE, reason: $reason);
    }

    public function isWorking(): bool
    {
        return $this->status === self::SHIFT;
    }

    public function scheduleId(): ?int
    {
        return $this->schedule?->id;
    }
}
