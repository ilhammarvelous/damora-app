<?php

namespace App\Http\Requests;

use App\Models\WorkSchedule;

class StoreWorkScheduleRequest extends WorkScheduleRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', WorkSchedule::class);
    }
}
