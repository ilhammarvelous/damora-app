<?php

namespace App\Http\Requests;

use App\Enums\DeductionAmountType;
use App\Enums\DeductionRuleType;
use App\Models\DeductionRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDeductionRuleRequest extends FormRequest
{
    public const MAX_FIXED_AMOUNT = 100_000_000;
    public const MAX_INTERVAL_MINUTES = 480;
    public const MAX_TOLERANCE_MINUTES = 240;

    public function authorize(): bool
    {
        return $this->user()->can('create', DeductionRule::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rule_type' => ['required', Rule::enum(DeductionRuleType::class)],
            'is_active' => ['required', 'boolean'],
            'interval_minutes' => ['required_if:rule_type,terlambat', 'nullable', 'integer', 'between:1,'.self::MAX_INTERVAL_MINUTES],
            'tolerance_minutes' => ['nullable', 'integer', 'between:0,'.self::MAX_TOLERANCE_MINUTES],
            'amount_type' => ['required', Rule::enum(DeductionAmountType::class)],
            'amount' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['amount_type', 'amount', 'is_active'])) {
                return;
            }

            $amount = (float) $this->input('amount');

            if ($this->input('amount_type') === DeductionAmountType::FIXED->value) {
                if (abs($amount - floor($amount)) > 1e-9) {
                    $validator->errors()->add('amount', 'Nominal tetap harus bilangan bulat rupiah.');
                } elseif ($amount > self::MAX_FIXED_AMOUNT) {
                    $validator->errors()->add('amount', 'Nominal tetap maksimal Rp '.number_format(self::MAX_FIXED_AMOUNT, 0, ',', '.').'.');
                }
            } else {
                if ($amount > 100) {
                    $validator->errors()->add('amount', 'Persentase maksimal 100.');
                } elseif (abs(round($amount, 2) - $amount) > 1e-9) {
                    $validator->errors()->add('amount', 'Persentase maksimal dua angka di belakang koma.');
                }
            }

            if ($this->boolean('is_active') && $amount <= 0 && ! $validator->errors()->has('amount')) {
                $validator->errors()->add('amount', 'Nominal harus lebih dari 0 bila aturan diaktifkan.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'rule_type' => 'jenis potongan',
            'is_active' => 'status aturan',
            'interval_minutes' => 'kelipatan menit',
            'tolerance_minutes' => 'toleransi',
            'amount_type' => 'jenis nominal',
            'amount' => 'nominal',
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
            'required_if' => ':attribute wajib diisi untuk potongan terlambat.',
            'integer' => ':attribute harus bilangan bulat.',
            'numeric' => ':attribute harus berupa angka.',
            'min' => ':attribute tidak boleh negatif.',
            'between' => ':attribute harus di antara :min dan :max menit.',
            'boolean' => ':attribute tidak valid.',
            'enum' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
        ];
    }
}
