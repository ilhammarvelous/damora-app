<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Holiday */
class HolidayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'holiday_date' => $this->holiday_date->toDateString(),
            'weekday' => $this->holiday_date->isoWeekday(), // Senin = 1 sampai Minggu = 7
            'name' => $this->name,
        ];
    }
}
