<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWorkScheduleEmployeesRequest extends FormRequest
{
    public const MAX_EMPLOYEES = 200;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('workSchedule'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_EMPLOYEES],
            'employee_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_ids.required' => 'Pilih minimal satu karyawan.',
            'employee_ids.min' => 'Pilih minimal satu karyawan.',
            'employee_ids.max' => 'Karyawan maksimal :max orang sekali tambah.',
            'employee_ids.array' => 'Daftar karyawan tidak valid.',
            'employee_ids.*.integer' => 'Pilihan karyawan tidak valid.',
            'employee_ids.*.min' => 'Pilihan karyawan tidak valid.',
            'employee_ids.*.distinct' => 'Ada karyawan yang dipilih dua kali.',
        ];
    }
}
