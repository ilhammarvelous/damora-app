<?php

namespace App\Http\Requests;

use App\Models\ShiftRoster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveShiftRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ShiftRoster::class);
    }

    /**
     * Setiap entri: shift (isi schedule_id), off (libur), atau clear (kembali ke jadwal otomatis).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1', 'max:1000'],
            'entries.*.employee_id' => ['required', 'integer', 'min:1'],
            'entries.*.work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'entries.*.mode' => ['required', Rule::in(['shift', 'off', 'clear'])],
            'entries.*.schedule_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $entries = $this->input('entries');

            if (! is_array($entries)) {
                return;
            }

            $seen = [];

            foreach ($entries as $i => $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                if (($entry['mode'] ?? null) === 'shift' && empty($entry['schedule_id'])) {
                    $validator->errors()->add("entries.$i.schedule_id", 'Shift wajib dipilih.');
                }

                $key = ($entry['employee_id'] ?? '').'|'.($entry['work_date'] ?? '');

                if (isset($seen[$key])) {
                    $validator->errors()->add("entries.$i.work_date", 'Ada entri ganda untuk karyawan dan tanggal yang sama.');
                }

                $seen[$key] = true;
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'entries' => 'perubahan roster',
            'entries.*.employee_id' => 'karyawan',
            'entries.*.work_date' => 'tanggal',
            'entries.*.mode' => 'jenis perubahan',
            'entries.*.schedule_id' => 'shift',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'array' => ':attribute tidak valid.',
            'min' => ':attribute tidak valid.',
            'integer' => ':attribute tidak valid.',
            'in' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
            'entries.max' => 'Maksimal 1000 perubahan dalam satu kali simpan.',
        ];
    }
}
