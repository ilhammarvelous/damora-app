<?php

namespace App\Http\Requests;

class UpdateEmployeeRequest extends EmployeeRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('employee'));
    }

    public function rules(): array
    {
        return [...parent::rules(), 'remove_photo' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'remove_photo' => 'hapus foto'];
    }
}
