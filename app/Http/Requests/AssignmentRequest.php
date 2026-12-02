<?php

namespace App\Http\Requests;

use App\Support\CompanyTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class AssignmentRequest extends FormRequest
{
    // Batas radius sama dengan lokasi kantor (LocationRequest)
    public const MIN_RADIUS_M = 10;
    public const MAX_RADIUS_M = 500;
    public const MAX_SPAN_DAYS = 31;
    public const MAX_EMPLOYEES = 200;

    protected function prepareForValidation(): void
    {
        // Spasi berlebih pada judul dirapikan
        if (is_string($this->input('title'))) {
            $this->merge(['title' => preg_replace('/\s+/', ' ', trim($this->input('title')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,6'],
            'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,6'],
            'radius_m' => ['required', 'integer', 'between:'.self::MIN_RADIUS_M.','.self::MAX_RADIUS_M],
            'start_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'end_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_EMPLOYEES],
            'employee_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['start_at', 'end_at'])) {
                return;
            }

            $timezone = $this->user()->company->timezone;
            $start = CompanyTime::parse((string) $this->input('start_at'), $timezone);
            $end = CompanyTime::parse((string) $this->input('end_at'), $timezone);

            if ($start === null) {
                $validator->errors()->add('start_at', 'Waktu mulai tidak valid.');
            }

            if ($end === null) {
                $validator->errors()->add('end_at', 'Waktu selesai tidak valid.');
            }

            if ($start === null || $end === null) {
                return;
            }

            if ($end->lte($start)) {
                $validator->errors()->add('end_at', 'Waktu selesai harus setelah waktu mulai.');
            } elseif ($end->gt($start->addDays(self::MAX_SPAN_DAYS))) {
                $validator->errors()->add('end_at', 'Durasi penugasan maksimal '.self::MAX_SPAN_DAYS.' hari.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'description' => 'deskripsi',
            'address' => 'alamat',
            'latitude' => 'lintang',
            'longitude' => 'bujur',
            'radius_m' => 'radius absen',
            'start_at' => 'waktu mulai',
            'end_at' => 'waktu selesai',
            'employee_ids' => 'sales yang ditugaskan',
            'employee_ids.*' => 'sales yang ditugaskan',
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
            'numeric' => ':attribute harus berupa angka.',
            'integer' => ':attribute tidak valid.',
            'between' => ':attribute harus di antara :min dan :max.',
            'decimal' => ':attribute maksimal :decimal angka di belakang koma.',
            'date_format' => ':attribute harus berformat tanggal dan jam yang valid.',
            'employee_ids.required' => 'Pilih minimal satu sales.',
            'employee_ids.min' => 'Pilih minimal satu sales.',
            'employee_ids.max' => 'Sales maksimal :max orang per penugasan.',
            'employee_ids.*.distinct' => 'Ada sales yang dipilih dua kali.',
        ];
    }
}
