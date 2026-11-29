<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WorkSchedule */
class WorkScheduleOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'shift_code' => $this->shift_code,
            'clock_in_time' => substr((string) $this->clock_in_time, 0, 5),
            'clock_out_time' => substr((string) $this->clock_out_time, 0, 5),
            'crosses_midnight' => $this->crosses_midnight,
            'is_default' => $this->is_default,
        ];
    }
}
