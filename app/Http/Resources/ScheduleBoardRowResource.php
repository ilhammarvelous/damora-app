<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Employee */
class ScheduleBoardRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'position_name' => $this->position?->name,
            'schedule_name' => $this->workSchedule?->name,   // kolom "Pola Default"
            'schedule_type' => $this->workSchedule?->type->value,
            'photo_url' => $this->photo_file_id === null ? null : route('employees.photo', $this->id).'?v='.$this->photo_file_id,
            'cells' => $this->getAttribute('board_cells') ?? [],
        ];
    }
}
