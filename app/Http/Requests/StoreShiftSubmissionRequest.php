<?php

namespace App\Http\Requests;

use App\Models\ShiftSubmission;
use Illuminate\Foundation\Http\FormRequest;

class StoreShiftSubmissionRequest extends FormRequest
{
    public const MAX_ENTRIES = 1500;

    public function authorize(): bool
    {
        return $this->user()->can('create', ShiftSubmission::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer', 'min:1'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:2100-01-01'],
            'entries' => ['required', 'array', 'min:1', 'max:'.self::MAX_ENTRIES],
            'entries.*.employee_id' => ['required', 'integer', 'min:1'],
            'entries.*.work_date' => ['required', 'date_format:Y-m-d'],
            'entries.*.work_schedule_id' => ['nullable', 'integer', 'min:1'], // kosong = libur
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'location_id' => 'kantor', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai',
            'entries' => 'isi jadwal', 'entries.*.employee_id' => 'karyawan',
            'entries.*.work_date' => 'tanggal', 'entries.*.work_schedule_id' => 'jam kerja',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute tidak valid.',
            'min' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar atau lebih awal dari tanggal mulai.',
            'before' => ':attribute tidak wajar.',
            'entries.required' => 'Isi minimal satu sel jadwal sebelum mengajukan.',
            'entries.min' => 'Isi minimal satu sel jadwal sebelum mengajukan.',
            'entries.max' => 'Isi jadwal maksimal :max sel sekali ajukan.',
        ];
    }
}
