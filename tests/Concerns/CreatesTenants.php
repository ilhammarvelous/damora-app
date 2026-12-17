<?php

namespace Tests\Concerns;

use App\Enums\AccountStatus;
use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CreatesTenants
{
    protected function createCompany(string $name): Company
    {
        return Company::create([
            'name' => $name,
            'timezone' => 'Asia/Jakarta',
            'initial_geofence_radius_m' => 50,
            'status' => CompanyStatus::ACTIVE,
        ]);
    }

    protected function createUser(Company $company, UserRole $role, string $email): User
    {
        $user = new User();
        $user->forceFill([
            'company_id' => $company->id,
            'role' => $role,
            'email' => $email,
            'password_hash' => 'rahasia-uji',
            'status' => AccountStatus::ACTIVE,
            'must_change_password' => false,
        ])->save();

        return $user;
    }

    protected function createOwner(Company $company, string $email = 'owner@a.test'): User
    {
        return $this->createUser($company, UserRole::OWNER, $email);
    }

    // Karyawan langsung lewat basis data. Yang aktif wajib punya foto wajah referensi (CHECK basis data).
    // protected function insertEmployee(Company $company, User $uploader, string $code, bool $active = false, string $category = 'staf_kantor'): int
    // {
    //     $account = $this->createUser($company, UserRole::EMPLOYEE, strtolower($code).'-'.$company->id.'@x.test');

    //     $row = [
    //         'company_id' => $company->id,
    //         'user_id' => $account->id,
    //         'employee_code' => $code,
    //         'full_name' => 'Karyawan '.$code,
    //         'category' => $category,
    //         'start_date' => '2020-01-01',
    //         'status' => $active ? 'aktif' : 'nonaktif',
    //     ];

    //     if ($active) {
    //         $fileId = DB::table('files')->insertGetId([
    //             'company_id' => $company->id,
    //             'purpose' => 'face_reference',
    //             'storage_key' => 'dummy/'.$company->id.'/'.strtolower($code).'-'.Str::lower(Str::random(8)).'.jpg',
    //             'mime_type' => 'image/jpeg',
    //             'size_bytes' => 1024,
    //             'sha256' => hash('sha256', $company->id.'|'.$code.'|'.Str::random(8)),
    //             'uploaded_by' => $uploader->id,
    //         ]);

    //         $row += [
    //             'face_photo_file_id' => $fileId,
    //             'face_embedding' => Crypt::encryptString(json_encode([0.1, 0.2])),
    //             'face_model_version' => 'uji-1',
    //             'face_enrolled_at' => now(),
    //             'face_enrolled_by' => $uploader->id,
    //         ];
    //     }

    //     return DB::table('employees')->insertGetId($row);
    // }

    // Karyawan langsung lewat basis data (tanpa melewati formulir)
    protected function insertEmployee(Company $company, User $uploader, string $code, bool $active = false, string $category = 'staf_kantor'): int
    {
        $email = strtolower($code).'-'.$company->id.'@x.test';
        $account = $this->createUser($company, UserRole::EMPLOYEE, $email);

        return DB::table('employees')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $account->id,
            'employee_code' => $code,
            'full_name' => 'Karyawan '.$code,
            'email' => $email,
            'phone' => '0812000000',
            'category' => $category,
            'start_date' => '2020-01-01',
            'status' => $active ? 'aktif' : 'nonaktif',
        ]);
    }
}
