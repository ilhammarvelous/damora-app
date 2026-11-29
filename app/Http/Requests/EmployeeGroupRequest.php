<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class EmployeeGroupRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Spasi berlebih dirapikan: "  Tim   Gudang " menjadi "Tim Gudang"
        $this->merge(['name' => preg_replace('/\s+/', ' ', trim((string) $this->input('name')))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ignoreId = $this->route('employeeGroup')?->id;

        return [
            'name' => [
                'required', 'string', 'max:100',
                // Nama unik per perusahaan tanpa memandang huruf besar kecil
                function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                    $taken = DB::table('employee_groups')
                        ->where('company_id', $this->user()->company_id)
                        ->whereRaw('lower(name) = ?', [Str::lower((string) $value)])
                        ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($taken) {
                        $fail('Nama kelompok sudah dipakai di perusahaan Anda.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama kelompok'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
        ];
    }
}
