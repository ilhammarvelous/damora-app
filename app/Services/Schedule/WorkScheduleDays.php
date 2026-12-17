<?php

namespace App\Services\Schedule;

use App\Enums\WorkScheduleType;
use App\Models\WorkSchedule;
use App\Support\WorkTime;
use Illuminate\Support\Facades\DB;

class WorkScheduleDays
{
    /**
     * Baris hari dari isian formulir. Office: tujuh hari. Shift: satu baris (hari 0) untuk semua hari.
     * Lembur dan total jam dihitung server, bukan dari input.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public function rows(WorkScheduleType $type, array $data): array
    {
        if ($type === WorkScheduleType::SHIFT) {
            return [$this->row(0, $data, true)];
        }

        $byDay = collect($data['days'])->keyBy(fn ($day) => (int) $day['day_of_week']);

        return collect(range(1, 7))
            ->map(fn (int $day) => $this->row($day, $byDay[$day], filter_var($byDay[$day]['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->all();
    }

    /** @param  list<array<string, mixed>>  $rows */
    public function replace(WorkSchedule $schedule, array $rows): void
    {
        DB::table('work_schedule_days')->where('work_schedule_id', $schedule->id)->delete();

        $now = now();

        DB::table('work_schedule_days')->insert(array_map(fn (array $row) => $row + [
            'work_schedule_id' => $schedule->id,
            'schedule_type' => $schedule->type->value,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    /** @param  array<string, mixed>  $d */
    private function row(int $day, array $d, bool $active): array
    {
        $start = (string) $d['start_time'];
        $end = (string) $d['end_time'];
        $breakStart = filled($d['break_start_time'] ?? null) ? (string) $d['break_start_time'] : null;
        $breakEnd = $breakStart === null || blank($d['break_end_time'] ?? null) ? null : (string) $d['break_end_time'];

        return [
            'day_of_week' => $day,
            'is_active' => $active,
            'check_in_open_minutes' => (int) $d['check_in_open_minutes'],
            'start_time' => $start,
            'late_tolerance_minutes' => (int) $d['late_tolerance_minutes'],
            'end_time' => $end,
            'break_start_time' => $breakEnd === null ? null : $breakStart,
            'break_end_time' => $breakEnd,
            'crosses_midnight' => WorkTime::crossesMidnight($start, $end),
            'work_minutes' => WorkTime::workMinutes($start, $end, $breakEnd === null ? null : $breakStart, $breakEnd),
        ];
    }
}
