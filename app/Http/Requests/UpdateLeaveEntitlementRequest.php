<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeaveEntitlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('employee'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Kosong berarti mengikuti hak cuti bawaan perusahaan
        return ['annual_leave_days' => ['nullable', 'integer', 'between:0,365']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['annual_leave_days' => 'hak cuti'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'integer' => ':attribute harus berupa bilangan bulat.',
            'between' => ':attribute harus di antara :min dan :max hari.',
        ];
    }
}
