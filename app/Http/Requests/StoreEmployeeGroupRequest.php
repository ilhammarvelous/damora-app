<?php

namespace App\Http\Requests;

use App\Models\EmployeeGroup;

class StoreEmployeeGroupRequest extends EmployeeGroupRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', EmployeeGroup::class);
    }
}
