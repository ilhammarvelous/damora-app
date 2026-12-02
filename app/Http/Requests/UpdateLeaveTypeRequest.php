<?php

namespace App\Http\Requests;

class UpdateLeaveTypeRequest extends LeaveTypeRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('leaveType'));
    }
}
