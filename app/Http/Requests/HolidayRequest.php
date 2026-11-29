<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class HolidayRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'holiday_date' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01',
                Rule::unique('holidays', 'holiday_date')
                    ->where('company_id', $this->user()->company_id)
                    ->ignore($this->route('holiday')?->id),
            ],
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['holiday_date' => 'tanggal', 'name' => 'nama hari libur'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
            'holiday_date.unique' => 'Tanggal ini sudah terdaftar sebagai hari libur.',
        ];
    }
}
