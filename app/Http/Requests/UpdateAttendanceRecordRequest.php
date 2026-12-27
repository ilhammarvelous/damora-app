<?php

namespace App\Http\Requests;

class UpdateAttendanceRecordRequest extends AttendanceRecordRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('attendanceDay'));
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'remove_photo_in' => ['nullable', 'boolean'],
            'remove_photo_out' => ['nullable', 'boolean'],
        ];
    }
}
