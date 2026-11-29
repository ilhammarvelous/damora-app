<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ScheduleAssignment */
class ScheduleAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hm = fn (?string $time) => $time === null ? null : substr($time, 0, 5);

        return [
            'id' => $this->id,
            'target_type' => $this->employee_id !== null ? 'employee' : 'group',
            'target_id' => $this->employee_id ?? $this->group_id,
            'target_name' => $this->employee?->full_name ?? $this->group?->name,
            'target_code' => $this->employee?->employee_code,
            'schedule_id' => $this->schedule_id,
            'schedule_name' => $this->schedule?->name,
            'schedule_code' => $this->schedule?->shift_code,
            'clock_in_time' => $hm($this->schedule?->clock_in_time),
            'clock_out_time' => $hm($this->schedule?->clock_out_time),
            'crosses_midnight' => (bool) $this->schedule?->crosses_midnight,
            'effective_from' => $this->effective_from->toDateString(),
            'effective_until' => $this->effective_until?->toDateString(),
            'phase' => $this->phase, // diisi controller: akan_datang, berlaku, berakhir
            'can_end' => $this->phase !== 'berakhir',
        ];
    }
}
