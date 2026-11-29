<?php

namespace App\Services\Schedule;

use App\Models\WorkSchedule;

/**
 * Hasil penentuan jadwal satu karyawan pada satu tanggal.
 *  - status shift   : karyawan bekerja dengan $schedule
 *  - status day_off : libur. reason = roster | holiday | non_work_day
 *  - status none    : tidak ada jadwal. reason = not_employed | no_schedule
 */
final readonly class ResolvedShift
{
    public const SHIFT = 'shift';
    public const DAY_OFF = 'day_off';
    public const NONE = 'none';

    public const SOURCE_ROSTER = 'roster';
    public const SOURCE_INDIVIDUAL = 'individual';
    public const SOURCE_GROUP = 'group';
    public const SOURCE_DEFAULT = 'default';

    public function __construct(
        public string $status,
        public ?WorkSchedule $schedule = null,
        public ?string $source = null,
        public ?string $reason = null,
        public ?string $holidayName = null,
    ) {}

    public static function shift(WorkSchedule $schedule, string $source): self
    {
        return new self(self::SHIFT, $schedule, $source);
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
