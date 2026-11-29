<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeGroupMembersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('employeeGroup'));
    }

    /**
     * Daftar lengkap anggota yang diinginkan (bukan selisih). Daftar kosong berarti semua anggota dikeluarkan.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_ids' => ['present', 'array', 'max:2000'],
            'employee_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_ids.present' => 'Daftar anggota wajib dikirim.',
            'employee_ids.array' => 'Daftar anggota tidak valid.',
            'employee_ids.max' => 'Anggota maksimal :max karyawan.',
            'employee_ids.*.integer' => 'Pilihan karyawan tidak valid.',
            'employee_ids.*.distinct' => 'Ada karyawan yang dipilih dua kali.',
        ];
    }
}
