<?php

namespace App\Http\Requests;

use App\Models\Position;
use App\Rules\UniqueNamePerCompany;
use Illuminate\Foundation\Http\FormRequest;

class PositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $position = $this->route('position');

        return $position !== null
            ? $this->user()->can('update', $position)
            : $this->user()->can('create', Position::class);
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
                new UniqueNamePerCompany('positions', (int) $this->user()->company_id, 'Nama jabatan sudah dipakai di perusahaan Anda.', $this->route('position')?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama', 'description' => 'deskripsi'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'max' => ':attribute maksimal :max karakter.'];
    }
}
