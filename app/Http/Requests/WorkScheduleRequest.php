<?php

namespace App\Http\Requests;

use App\Enums\WorkScheduleType;
use App\Models\WorkSchedule;
use App\Rules\UniqueNamePerCompany;
use App\Support\WorkTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class WorkScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('workSchedule');

        return $schedule !== null
            ? $this->user()->can('update', $schedule)
            : $this->user()->can('create', WorkSchedule::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/', ' ', trim($this->input('name')))]);
        }
    }

    private function scheduleType(): ?WorkScheduleType
    {
        return $this->route('workSchedule')?->type ?? WorkScheduleType::tryFrom((string) $this->input('type'));
    }

    /** @return array<string, mixed> aturan satu baris jam; $prefix kosong (Shift) atau "days.*." (Office) */
    private function dayRules(string $prefix): array
    {
        return [
            $prefix.'check_in_open_minutes' => ['required', 'integer', 'between:0,240'],
            $prefix.'start_time' => ['required', 'date_format:H:i'],
            $prefix.'late_tolerance_minutes' => ['required', 'integer', 'between:0,120'],
            $prefix.'end_time' => ['required', 'date_format:H:i'],
            $prefix.'break_start_time' => ['nullable', 'date_format:H:i'],
            $prefix.'break_end_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->route('workSchedule') === null;

        $rules = [
            'name' => [
                'required', 'string', 'max:100',
                new UniqueNamePerCompany('work_schedules', (int) $this->user()->company_id, 'Nama jam kerja sudah dipakai di perusahaan Anda.', $this->route('workSchedule')?->id),
            ],
        ];

        if ($creating) {
            $rules['type'] = ['required', Rule::enum(WorkScheduleType::class)];
        }

        if ($this->scheduleType() === WorkScheduleType::OFFICE) {
            return $rules + [
                'days' => ['required', 'array', 'size:7'],
                'days.*.day_of_week' => ['required', 'integer', 'between:1,7', 'distinct'],
                'days.*.is_active' => ['required', 'boolean'],
            ] + $this->dayRules('days.*.');
        }

        return $rules + $this->dayRules('');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $type = $this->scheduleType();
            $errors = $validator->errors();

            if ($type === null) {
                return;
            }

            // Baris yang diperiksa: kunci galat => data
            $rows = $type === WorkScheduleType::OFFICE
                ? collect((array) $this->input('days'))->mapWithKeys(fn ($day, $i) => ["days.{$i}." => (array) $day])->all()
                : ['' => $this->all()];

            foreach ($rows as $prefix => $row) {
                $start = $row['start_time'] ?? null;
                $end = $row['end_time'] ?? null;
                $breakStart = filled($row['break_start_time'] ?? null) ? $row['break_start_time'] : null;
                $breakEnd = filled($row['break_end_time'] ?? null) ? $row['break_end_time'] : null;

                if (! is_string($start) || ! is_string($end) || $errors->has($prefix.'start_time') || $errors->has($prefix.'end_time')) {
                    continue;
                }

                if ($start === $end) {
                    $errors->add($prefix.'end_time', 'Jam selesai tidak boleh sama dengan jam mulai.');
                    continue;
                }

                if (($breakStart === null) !== ($breakEnd === null)) {
                    $errors->add($prefix.'break_end_time', 'Isi jam mulai dan jam selesai istirahat, atau kosongkan keduanya.');
                    continue;
                }

                if ($breakStart !== null && ! $errors->has($prefix.'break_start_time') && ! $errors->has($prefix.'break_end_time')) {
                    if (! WorkTime::breakFits($start, $end, $breakStart, $breakEnd)) {
                        $errors->add($prefix.'break_end_time', 'Jam istirahat harus berada di dalam jam kerja.');
                    } elseif (WorkTime::workMinutes($start, $end, $breakStart, $breakEnd) <= 0) {
                        $errors->add($prefix.'break_end_time', 'Jam istirahat tidak boleh menghabiskan seluruh jam kerja.');
                    }
                }
            }

            // Office: minimal satu hari aktif
            if ($type === WorkScheduleType::OFFICE && ! $errors->has('days')) {
                $anyActive = collect((array) $this->input('days'))->contains(fn ($day) => filter_var($day['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN));

                if (! $anyActive) {
                    $errors->add('days', 'Aktifkan minimal satu hari kerja.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama', 'type' => 'tipe jam kerja', 'days' => 'hari',
            'days.*.day_of_week' => 'hari', 'days.*.is_active' => 'status hari',
            'check_in_open_minutes' => 'batas awal presensi', 'days.*.check_in_open_minutes' => 'batas awal presensi',
            'start_time' => 'jam kerja mulai', 'days.*.start_time' => 'jam kerja mulai',
            'late_tolerance_minutes' => 'batas akhir presensi', 'days.*.late_tolerance_minutes' => 'batas akhir presensi',
            'end_time' => 'jam kerja selesai', 'days.*.end_time' => 'jam kerja selesai',
            'break_start_time' => 'istirahat mulai', 'days.*.break_start_time' => 'istirahat mulai',
            'break_end_time' => 'istirahat selesai', 'days.*.break_end_time' => 'istirahat selesai',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'between' => ':attribute harus di antara :min dan :max.',
            'date_format' => ':attribute harus berformat jam:menit (contoh 08:00).',
            'enum' => ':attribute tidak valid.',
            'boolean' => ':attribute tidak valid.',
            'size' => ':attribute harus berisi tujuh hari.',
            'distinct' => 'Ada hari yang terisi dua kali.',
        ];
    }
}
