<?php

namespace App\Http\Requests;

use App\Models\Department;
use App\Rules\UniqueNamePerCompany;
use Illuminate\Foundation\Http\FormRequest;

class DepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $department = $this->route('department');

        return $department !== null
            ? $this->user()->can('update', $department)
            : $this->user()->can('create', Department::class);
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
                new UniqueNamePerCompany('departments', (int) $this->user()->company_id, 'Nama departemen sudah dipakai di perusahaan Anda.', $this->route('department')?->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'max' => ':attribute maksimal :max karakter.'];
    }
}
