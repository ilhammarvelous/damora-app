<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WorkSchedule */
class WorkScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hm = fn (?string $time) => $time === null ? null : substr($time, 0, 5);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'shift_code' => $this->shift_code,
            'clock_in_time' => $hm($this->clock_in_time),
            'break_start_time' => $hm($this->break_start_time),
            'break_end_time' => $hm($this->break_end_time),
            'clock_out_time' => $hm($this->clock_out_time),
            'crosses_midnight' => $this->crosses_midnight,
            'late_tolerance_minutes' => $this->late_tolerance_minutes,
            'clock_in_opens_minutes_before' => $this->clock_in_opens_minutes_before,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'work_days' => $this->whenLoaded('days', fn () => $this->workDayNumbers(), []),
        ];
    }
}
