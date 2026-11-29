<?php

namespace App\Http\Requests;

use App\Models\ScheduleAssignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScheduleAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ScheduleAssignment::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target_type' => ['required', Rule::in(['employee', 'group'])],
            'target_id' => ['required', 'integer', 'min:1'],
            'schedule_id' => ['required', 'integer', 'min:1'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'effective_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'target_type' => 'jenis sasaran',
            'target_id' => 'sasaran',
            'schedule_id' => 'shift',
            'effective_from' => 'tanggal mulai',
            'effective_until' => 'tanggal berakhir',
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
            'in' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak boleh sebelum tanggal mulai.',
            'before' => ':attribute tidak wajar.',
            'effective_from.after_or_equal' => 'Tanggal mulai tidak wajar.',
        ];
    }
}
