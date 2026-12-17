<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Diisi lewat WorkScheduleDays, tidak dari input
class WorkScheduleDay extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'crosses_midnight' => 'boolean',
            'day_of_week' => 'integer',
            'check_in_open_minutes' => 'integer',
            'late_tolerance_minutes' => 'integer',
            'work_minutes' => 'integer',
        ];
    }

    // Jam tanpa detik: "08:00:00" menjadi "08:00"
    public function hm(string $attribute): ?string
    {
        $value = $this->getAttribute($attribute);

        return $value === null ? null : substr((string) $value, 0, 5);
    }

    /** @return array<string, mixed> */
    public function toDetail(): array
    {
        return [
            'day_of_week' => $this->day_of_week,
            'is_active' => $this->is_active,
            'check_in_open_minutes' => $this->check_in_open_minutes,
            'start_time' => $this->hm('start_time'),
            'late_tolerance_minutes' => $this->late_tolerance_minutes,
            'end_time' => $this->hm('end_time'),
            'break_start_time' => $this->hm('break_start_time'),
            'break_end_time' => $this->hm('break_end_time'),
            'crosses_midnight' => $this->crosses_midnight,
            'work_minutes' => $this->work_minutes,
        ];
    }

    public function workSchedule(): BelongsTo { return $this->belongsTo(WorkSchedule::class); }
}
