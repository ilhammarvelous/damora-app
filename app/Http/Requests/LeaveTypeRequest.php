<?php

namespace App\Http\Requests;

use App\Models\LeaveType;
use App\Rules\UniqueNamePerCompany;
use Illuminate\Foundation\Http\FormRequest;

class LeaveTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $type = $this->route('leaveType');

        return $type !== null ? $this->user()->can('update', $type) : $this->user()->can('create', LeaveType::class);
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
                'required', 'string', 'max:60',
                new UniqueNamePerCompany('leave_types', (int) $this->user()->company_id, 'Nama jenis cuti sudah dipakai di perusahaan Anda.', $this->route('leaveType')?->id),
            ],
            'days' => ['required', 'integer', 'between:1,365'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama', 'days' => 'jumlah hari'];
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
        ];
    }
}
