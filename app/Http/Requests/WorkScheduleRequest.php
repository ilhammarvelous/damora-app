<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class WorkScheduleRequest extends FormRequest
{
    // Batas ini juga ada di frontend: features/work-schedules/constants.js
    public const MAX_TOLERANCE_MINUTES = 120;
    public const MAX_OPEN_MINUTES = 240;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('work_schedules', 'name')
                    ->where('company_id', $this->user()->company_id)
                    ->ignore($this->route('workSchedule')),
            ],
            'shift_code' => ['nullable', 'string', 'max:20'],
            'clock_in_time' => ['required', 'date_format:H:i'],
            'clock_out_time' => ['required', 'date_format:H:i', 'different:clock_in_time'],
            'break_start_time' => ['nullable', 'date_format:H:i', 'required_with:break_end_time'],
            'break_end_time' => ['nullable', 'date_format:H:i', 'required_with:break_start_time'],
            'late_tolerance_minutes' => ['required', 'integer', 'between:0,'.self::MAX_TOLERANCE_MINUTES],
            'clock_in_opens_minutes_before' => ['required', 'integer', 'between:0,'.self::MAX_OPEN_MINUTES],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7', 'distinct'],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /**
     * Istirahat harus berada di dalam shift (mendukung shift yang melewati tengah malam).
     * Aturannya sama dengan CHECK work_schedules_order_chk, sehingga basis data tidak pernah menolaknya.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! $this->filled('break_start_time')) {
                    return;
                }

                $in = $this->minutes($this->input('clock_in_time'));
                $out = $this->minutes($this->input('clock_out_time'));
                if ($out < $in) {
                    $out += 1440;
                }

                $start = $this->minutes($this->input('break_start_time'));
                $end = $this->minutes($this->input('break_end_time'));
                if ($start < $in) {
                    $start += 1440;
                }
                if ($end < $in) {
                    $end += 1440;
                }

                if (! ($in < $start && $start < $end && $end < $out)) {
                    $validator->errors()->add(
                        'break_start_time',
                        'Jam istirahat harus berada di antara jam masuk dan jam pulang, dan jam selesai harus setelah jam mulai.',
                    );
                }
            },
        ];
    }

    private function minutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama shift',
            'shift_code' => 'kode shift',
            'clock_in_time' => 'jam masuk',
            'clock_out_time' => 'jam pulang',
            'break_start_time' => 'jam mulai istirahat',
            'break_end_time' => 'jam selesai istirahat',
            'late_tolerance_minutes' => 'toleransi terlambat',
            'clock_in_opens_minutes_before' => 'waktu absen dibuka',
            'work_days' => 'hari kerja',
            'work_days.*' => 'hari kerja',
            'is_default' => 'shift default',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'required_with' => ':attribute wajib diisi bila jam istirahat lainnya diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'unique' => ':attribute sudah dipakai di perusahaan Anda.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'between' => ':attribute harus di antara :min dan :max.',
            'date_format' => ':attribute harus berformat jam:menit, contoh 07:30.',
            'clock_out_time.different' => 'Jam pulang tidak boleh sama dengan jam masuk.',
            'work_days.required' => 'Pilih minimal satu hari kerja.',
            'work_days.min' => 'Pilih minimal satu hari kerja.',
        ];
    }
}
