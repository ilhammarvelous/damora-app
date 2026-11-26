<?php

namespace App\Http\Requests;

class UpdateEmployeeRequest extends EmployeeRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('employee'));
    }
}
