<?php

namespace App\Http\Requests;

use App\Enums\PayMethod;
use App\Models\EmployeePayRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayRateRequest extends FormRequest
{
    public const MAX_EMPLOYEES = 200;
    public const MAX_BASE_RATE = 1_000_000_000;
    public const MAX_OVERTIME_RATE = 10_000_000;

    public function authorize(): bool
    {
        return $this->user()->can('create', EmployeePayRate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_EMPLOYEES],
            'employee_ids.*' => ['integer', 'min:1', 'distinct'],
            'pay_method' => ['required', Rule::enum(PayMethod::class)],
            'base_rate' => ['required', 'integer', 'between:0,'.self::MAX_BASE_RATE],
            'overtime_rate_per_hour' => ['required', 'integer', 'between:0,'.self::MAX_OVERTIME_RATE],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_ids' => 'karyawan',
            'employee_ids.*' => 'karyawan',
            'pay_method' => 'metode gaji',
            'base_rate' => 'gaji dasar',
            'overtime_rate_per_hour' => 'tarif lembur per jam',
            'effective_from' => 'tanggal berlaku',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute harus bilangan bulat rupiah (tanpa titik atau koma).',
            'between' => ':attribute harus di antara :min dan :max.',
            'enum' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
            'employee_ids.required' => 'Pilih minimal satu karyawan.',
            'employee_ids.min' => 'Pilih minimal satu karyawan.',
            'employee_ids.max' => 'Karyawan maksimal :max orang sekali simpan.',
            'employee_ids.*.distinct' => 'Ada karyawan yang dipilih dua kali.',
        ];
    }
}
