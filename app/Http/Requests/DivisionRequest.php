<?php

namespace App\Http\Requests;

use App\Models\Division;
use App\Rules\UniqueNamePerCompany;
use Illuminate\Foundation\Http\FormRequest;

class DivisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $division = $this->route('division');

        return $division !== null
            ? $this->user()->can('update', $division)
            : $this->user()->can('create', Division::class);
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
                new UniqueNamePerCompany('divisions', (int) $this->user()->company_id, 'Nama divisi sudah dipakai di perusahaan Anda.', $this->route('division')?->id),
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
