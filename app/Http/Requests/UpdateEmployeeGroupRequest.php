<?php

namespace App\Http\Requests;

class UpdateEmployeeGroupRequest extends EmployeeGroupRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('employeeGroup'));
    }
}
