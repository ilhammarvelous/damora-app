<?php

namespace App\Http\Requests;

use App\Models\LeaveType;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLeaveSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', LeaveType::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'annual_leave_days' => ['required', 'integer', 'between:0,365'],
            'monthly_izin_quota_days' => ['nullable', 'numeric', 'between:0,31', 'decimal:0,1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['annual_leave_days' => 'hak cuti tahunan', 'monthly_izin_quota_days' => 'kuota izin per bulan'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'numeric' => ':attribute harus berupa angka.',
            'between' => ':attribute harus di antara :min dan :max.',
            'decimal' => ':attribute maksimal :decimal angka di belakang koma.',
        ];
    }
}
