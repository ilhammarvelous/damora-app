<?php

namespace App\Http\Requests;

use App\Enums\BloodType;
use App\Enums\EducationLevel;
use App\Enums\EmergencyRelationship;
use App\Enums\EmployeeCategory;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\Religion;
use App\Http\Requests\Concerns\ValidatesEmployeePhoto;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class EmployeeRequest extends FormRequest
{
    use ValidatesEmployeePhoto;

    public const MAX_LOCATIONS = 50;

    // Wajib ada nama sebelum @, domain berisi titik, dan akhiran minimal dua huruf (contoh: budi@perusahaan.com)
    private const EMAIL_PATTERN = '/^[^@\s]+@([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/';
    private const PHONE_PATTERN = '/^[0-9+\-\s()]+$/';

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
        $companyId = (int) $this->user()->company_id;
        $employee = $this->route('employee');
        $ignoreUserId = $employee?->user_id;
        $ref = fn (string $table) => ['nullable', 'integer', 'min:1', Rule::exists($table, 'id')->where('company_id', $companyId)];
        $date = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];
        $maxYear = (int) now()->year + 10;

        return [
            // Data wajib (mode Simpel)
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
            'phone' => ['required', 'string', 'max:25', 'regex:'.self::PHONE_PATTERN],
            'employee_code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/',
                Rule::unique('employees', 'employee_code')->where('company_id', $companyId)->ignore($employee?->id),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            'location_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_LOCATIONS],
            'location_ids.*' => ['integer', 'min:1', 'distinct', Rule::exists('locations', 'id')->where('company_id', $companyId)],
            'photo' => $this->photoRules(),

            // Data pribadi
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'religion' => ['nullable', Rule::enum(Religion::class)],
            'blood_type' => ['nullable', Rule::enum(BloodType::class)],
            'family_card_number' => ['nullable', 'digits:16'],
            'national_id_number' => ['nullable', 'digits:16'],
            'address' => ['nullable', 'string', 'max:500'],
            'domicile_city' => ['nullable', 'string', 'max:100'],
            'id_card_city' => ['nullable', 'string', 'max:100'],

            // Pendidikan, keluarga, kontak darurat
            'marital_status' => ['nullable', Rule::enum(MaritalStatus::class)],
            'last_education' => ['nullable', Rule::enum(EducationLevel::class)],
            'school_name' => ['nullable', 'string', 'max:150'],
            'major' => ['nullable', 'string', 'max:100'],
            'gpa' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'entry_year' => ['nullable', 'integer', 'between:1950,'.$maxYear],
            'graduation_year' => ['nullable', 'integer', 'between:1950,'.$maxYear],
            'emergency_contacts' => ['nullable', 'array'],
            'emergency_contacts.*' => ['nullable', 'string', 'max:25', 'regex:'.self::PHONE_PATTERN],

            // Data karyawan
            'employment_status_id' => $ref('employment_statuses'),
            'department_id' => $ref('departments'),
            'division_id' => $ref('divisions'),
            'position_id' => $ref('positions'),
            'work_schedule_id' => $ref('work_schedules'),
            'category' => ['nullable', Rule::enum(EmployeeCategory::class)],
            'level' => ['nullable', 'string', 'max:50'],
            'start_date' => $date,
            'position_start_date' => $date,
            'contract_start_date' => $date,
            'contract_end_date' => $date,

            // Payroll
            'tax_number' => ['nullable', 'digits:16'],
            'bank_name' => ['nullable', Rule::in(config('banks'))],
            'bank_account_number' => ['nullable', 'digits_between:5,30'],
            'bank_account_holder' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkPhoto($validator),

            function (Validator $validator) {
                $errors = $validator->errors();

                // Hanya lima hubungan kontak darurat yang dikenal
                $contacts = $this->input('emergency_contacts');
                if (is_array($contacts)) {
                    $allowed = array_column(EmergencyRelationship::cases(), 'value');

                    foreach (array_keys($contacts) as $key) {
                        if (! in_array($key, $allowed, true)) {
                            $errors->add('emergency_contacts', 'Hubungan kontak darurat tidak dikenal.');
                            break;
                        }
                    }
                }

                // Tahun lulus tidak boleh sebelum tahun masuk
                $entry = $this->input('entry_year');
                $graduation = $this->input('graduation_year');
                if (is_numeric($entry) && is_numeric($graduation) && (int) $graduation < (int) $entry && ! $errors->has('graduation_year')) {
                    $errors->add('graduation_year', 'Tahun lulus tidak boleh sebelum tahun masuk.');
                }

                // Tanggal berakhir kontrak hanya untuk status yang memilikinya
                $end = $this->input('contract_end_date');
                $start = $this->input('contract_start_date');

                if ($end !== null && ! $errors->has('contract_end_date')) {
                    $statusId = $this->input('employment_status_id');
                    $allowed = is_numeric($statusId) && (bool) DB::table('employment_statuses')
                        ->where('company_id', $this->user()->company_id)->where('id', (int) $statusId)->value('has_end_date');

                    if (! $allowed) {
                        $errors->add('contract_end_date', 'Tanggal berakhir kontrak hanya untuk status karyawan yang memiliki tanggal berakhir.');
                    } elseif ($start !== null && ! $errors->has('contract_start_date') && (string) $end < (string) $start) {
                        $errors->add('contract_end_date', 'Tanggal berakhir kontrak tidak boleh sebelum tanggal kontrak.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'full_name' => 'nama lengkap', 'email' => 'email', 'phone' => 'nomor telepon',
            'employee_code' => 'ID karyawan', 'password' => 'kata sandi', 'location_ids' => 'kantor',
            'location_ids.*' => 'kantor', 'photo' => 'foto',
            'birth_place' => 'tempat lahir', 'birth_date' => 'tanggal lahir', 'gender' => 'jenis kelamin',
            'religion' => 'agama', 'blood_type' => 'golongan darah',
            'family_card_number' => 'nomor KK', 'national_id_number' => 'nomor KTP',
            'address' => 'alamat domisili', 'domicile_city' => 'kota domisili', 'id_card_city' => 'kota sesuai KTP',
            'marital_status' => 'status pernikahan', 'last_education' => 'pendidikan terakhir',
            'school_name' => 'nama sekolah atau universitas', 'major' => 'jurusan', 'gpa' => 'nilai terakhir',
            'entry_year' => 'tahun masuk', 'graduation_year' => 'tahun lulus',
            'emergency_contacts' => 'kontak darurat', 'emergency_contacts.*' => 'nomor kontak darurat',
            'employment_status_id' => 'status karyawan', 'department_id' => 'departemen', 'division_id' => 'divisi',
            'position_id' => 'jabatan', 'work_schedule_id' => 'jam kerja', 'category' => 'kategori', 'level' => 'level',
            'start_date' => 'tanggal bergabung', 'position_start_date' => 'tanggal menjabat',
            'contract_start_date' => 'tanggal kontrak', 'contract_end_date' => 'tanggal berakhir kontrak',
            'tax_number' => 'NPWP', 'bank_name' => 'nama bank', 'bank_account_number' => 'nomor rekening',
            'bank_account_holder' => 'nama pemilik rekening',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->photoMessages(),
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'min' => ':attribute minimal :min karakter.',
            'integer' => ':attribute tidak valid.',
            'numeric' => ':attribute harus berupa angka.',
            'between' => ':attribute harus di antara :min dan :max.',
            'enum' => ':attribute tidak valid.',
            'in' => ':attribute tidak valid.',
            'exists' => ':attribute tidak ditemukan.',
            'unique' => ':attribute sudah dipakai di perusahaan Anda.',
            'digits' => ':attribute harus :digits digit angka.',
            'digits_between' => ':attribute harus berupa angka :min sampai :max digit.',
            'decimal' => ':attribute maksimal :decimal angka di belakang koma.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar.',
            'before' => ':attribute tidak wajar.',
            'before_or_equal' => ':attribute tidak boleh melewati hari ini.',
            'regex' => ':attribute tidak valid.',
            'email' => 'Format email tidak valid. Contoh: nama@perusahaan.com.',
            'email.regex' => 'Format email tidak valid. Contoh: nama@perusahaan.com.',
            'employee_code.regex' => 'ID karyawan hanya boleh huruf besar, angka, titik, garis bawah, dan tanda hubung.',
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda +, tanda -, dan tanda kurung.',
            'emergency_contacts.*.regex' => 'Nomor kontak darurat hanya boleh berisi angka, spasi, tanda +, tanda -, dan tanda kurung.',
            'location_ids.required' => 'Pilih minimal satu kantor.',
            'location_ids.min' => 'Pilih minimal satu kantor.',
            'location_ids.max' => 'Kantor maksimal :max pilihan.',
            'location_ids.*.exists' => 'Kantor tidak ditemukan.',
            'location_ids.*.distinct' => 'Ada kantor yang dipilih dua kali.',
        ];
    }
}
