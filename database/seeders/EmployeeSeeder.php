<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\FileMimeType;
use App\Enums\FilePurpose;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Employee;
use App\Models\File;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EmployeeSeeder extends Seeder
{
    private const COMPANY_NAME = 'PT Damora Jaya Abadi';
    private const OWNER_EMAIL = 'owner@damora.test';
    private const DUMMY_PASSWORD = 'KaryawanDev2026'; // hanya untuk lokal

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('EmployeeSeeder tidak boleh dijalankan di produksi.');
        }

        $company = Company::where('name', self::COMPANY_NAME)->first();

        if ($company === null) {
            throw new RuntimeException('Jalankan CompanySeeder terlebih dahulu.');
        }

        $rows = [
            ['K001', 'Budi Santoso', 'budi@damora.test', '081200000001', 'staf_kantor'],
            ['K002', 'Siti Rahma', 'siti@damora.test', '081200000002', 'staf_kantor'],
            ['K003', 'Andi Pratama', 'andi@damora.test', '081200000003', 'sales_lapangan'],
        ];

        foreach ($rows as [$code, $name, $email, $phone, $category]) {
            if (Employee::withoutGlobalScopes()->where('company_id', $company->id)->where('employee_code', $code)->exists()) {
                continue;
            }

            $account = new User();
            $account->forceFill([
                'company_id' => $company->id,
                'role' => 'karyawan',
                'email' => $email,
                'password_hash' => 'Karyawan#Dev2026',
                'status' => 'aktif',
                'must_change_password' => false,
            ])->save();

            $employee = new Employee();
            $employee->fill([
                'employee_code' => $code, 'full_name' => $name, 'phone' => $phone,
                'category' => $category, 'start_date' => '2026-01-05',
            ]);
            $employee->forceFill(['company_id' => $company->id, 'user_id' => $account->id, 'email' => $email, 'status' => 'aktif'])->save();

            $this->command?->info("Karyawan dibuat: {$name}");
        }
    }
}
