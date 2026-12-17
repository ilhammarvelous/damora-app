<?php

namespace App\Http\Requests;

use App\Models\EmploymentStatus;
use App\Rules\UniqueNamePerCompany;
use Illuminate\Foundation\Http\FormRequest;

class EmploymentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $status = $this->route('employmentStatus');

        return $status !== null
            ? $this->user()->can('update', $status)
            : $this->user()->can('create', EmploymentStatus::class);
    }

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
        return [
            'name' => [
                'required', 'string', 'max:100',
                new UniqueNamePerCompany('employment_statuses', (int) $this->user()->company_id, 'Nama status karyawan sudah dipakai di perusahaan Anda.', $this->route('employmentStatus')?->id),
            ],
            'has_end_date' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama', 'has_end_date' => 'tanggal berakhir'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'boolean' => ':attribute tidak valid.',
        ];
    }
}
