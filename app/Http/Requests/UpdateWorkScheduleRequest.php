<?php

namespace App\Http\Requests;

class UpdateWorkScheduleRequest extends WorkScheduleRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('workSchedule'));
    }
}
