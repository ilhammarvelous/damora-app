<?php

namespace App\Http\Requests;

use App\Models\LeaveType;

class StoreLeaveTypeRequest extends LeaveTypeRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', LeaveType::class);
    }
}
