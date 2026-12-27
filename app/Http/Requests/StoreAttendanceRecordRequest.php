<?php

namespace App\Http\Requests;

use App\Models\AttendanceDay;

class StoreAttendanceRecordRequest extends AttendanceRecordRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', AttendanceDay::class);
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            ...parent::rules(),
        ];
    }
}
