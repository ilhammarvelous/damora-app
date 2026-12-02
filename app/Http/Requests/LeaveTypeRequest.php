<?php

namespace App\Http\Requests;

use App\Enums\LeaveCategory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class LeaveTypeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/', ' ', trim($this->input('name')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ignoreId = $this->route('leaveType')?->id;

        return [
            'name' => [
                'required', 'string', 'max:60',
                // Nama unik per perusahaan tanpa memandang huruf besar kecil
                function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                    $taken = DB::table('leave_types')
                        ->where('company_id', $this->user()->company_id)
                        ->whereRaw('lower(name) = ?', [Str::lower((string) $value)])
                        ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($taken) {
                        $fail('Nama jenis izin sudah dipakai di perusahaan Anda.');
                    }
                },
            ],
            'category' => ['required', Rule::enum(LeaveCategory::class)],
            'counts_toward_quota' => ['required', 'boolean'],
            'monthly_quota_days' => ['nullable', 'numeric', 'between:0,31', 'multiple_of:0.5'],
            'is_paid' => ['required', 'boolean'],
            'requires_attachment' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['counts_toward_quota', 'monthly_quota_days'])) {
                return;
            }

            $counts = $this->boolean('counts_toward_quota');
            $quota = $this->input('monthly_quota_days');
            $hasQuota = $quota !== null && $quota !== '';

            if ($counts && ! $hasQuota) {
                $validator->errors()->add('monthly_quota_days', 'Kuota hari per bulan wajib diisi bila dihitung ke kuota.');
            }

            if (! $counts && $hasQuota) {
                $validator->errors()->add('monthly_quota_days', 'Kuota hanya bisa diisi bila dihitung ke kuota bulanan.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama jenis izin',
            'category' => 'kategori',
            'counts_toward_quota' => 'hitungan kuota',
            'monthly_quota_days' => 'kuota hari per bulan',
            'is_paid' => 'status berbayar',
            'requires_attachment' => 'kewajiban lampiran',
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
            'enum' => ':attribute tidak valid.',
            'boolean' => ':attribute tidak valid.',
            'numeric' => ':attribute harus berupa angka.',
            'between' => ':attribute harus di antara :min dan :max.',
            'multiple_of' => ':attribute harus kelipatan 0,5 hari.',
        ];
    }
}
