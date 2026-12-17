<?php

namespace App\Http\Requests;

use App\Enums\OvertimeRoundingMode;
use App\Models\OvertimeRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOvertimeRuleRequest extends FormRequest
{
    public const MAX_INTERVAL_MINUTES = 60;
    public const MAX_MINIMUM_MINUTES = 240;

    public function authorize(): bool
    {
        return $this->user()->can('create', OvertimeRule::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rounding_mode' => ['required', Rule::enum(OvertimeRoundingMode::class)],
            'rounding_interval_minutes' => ['required_unless:rounding_mode,tidak', 'nullable', 'integer', 'between:1,'.self::MAX_INTERVAL_MINUTES],
            'minimum_minutes' => ['required', 'integer', 'between:0,'.self::MAX_MINIMUM_MINUTES],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'rounding_mode' => 'cara pembulatan',
            'rounding_interval_minutes' => 'kelipatan pembulatan',
            'minimum_minutes' => 'lembur minimum',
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
            'required_unless' => ':attribute wajib diisi.',
            'integer' => ':attribute harus bilangan bulat.',
            'between' => ':attribute harus di antara :min dan :max menit.',
            'enum' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
        ];
    }
}
