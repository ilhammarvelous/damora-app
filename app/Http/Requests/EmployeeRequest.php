<?php

namespace App\Http\Requests;

use App\Enums\EmployeeCategory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

abstract class EmployeeRequest extends FormRequest
{
    // Wajib ada nama sebelum @, domain berisi titik, dan akhiran minimal dua huruf (contoh: budi@perusahaan.com)
    private const EMAIL_PATTERN = '/^[^@\s]+@([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/';

    protected function prepareForValidation(): void
    {
        $code = trim((string) $this->input('employee_code'));

        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email'))),
            'employee_code' => $code === '' ? null : Str::upper($code),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $ignoreUserId = $employee?->user_id;

        return [
            'employee_code' => [
                'nullable', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/',
                Rule::unique('employees', 'employee_code')
                    ->where('company_id', $this->user()->company_id)
                    ->ignore($employee?->id),
            ],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'string', 'max:190',
                config('damora.validate_email_dns') ? 'email:rfc,strict,dns' : 'email:rfc,strict',
                'regex:'.self::EMAIL_PATTERN,
                // Email login unik di seluruh aplikasi, tanpa memandang huruf besar kecil
                function (string $attribute, mixed $value, Closure $fail) use ($ignoreUserId) {
                    $taken = DB::table('users')
                        ->whereRaw('lower(email) = ?', [Str::lower((string) $value)])
                        ->when($ignoreUserId, fn ($query) => $query->where('id', '!=', $ignoreUserId))
                        ->exists();

                    if ($taken) {
                        $fail('Email sudah dipakai akun lain.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]+$/'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'category' => ['required', Rule::enum(EmployeeCategory::class)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_code' => 'kode karyawan',
            'full_name' => 'nama lengkap',
            'email' => 'email',
            'phone' => 'nomor HP',
            'job_title' => 'jabatan',
            'category' => 'kategori',
            'start_date' => 'tanggal mulai bekerja',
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
            'unique' => ':attribute sudah dipakai di perusahaan Anda.',
            'email' => 'Format email tidak valid. Contoh: nama@perusahaan.com.',
            'email.regex' => 'Format email tidak valid. Contoh: nama@perusahaan.com.',
            'enum' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
            'employee_code.regex' => 'Kode karyawan hanya boleh huruf besar, angka, titik, garis bawah, dan tanda hubung.',
            'phone.regex' => 'Nomor HP hanya boleh berisi angka, spasi, tanda +, tanda -, dan tanda kurung.',
        ];
    }


}
