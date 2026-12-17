<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\DeductionRule;
use App\Models\Employee;
use App\Models\EmployeePayRate;
use App\Models\OvertimeRule;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class PayrollSettingSeeder extends Seeder
{
    private const COMPANY_NAME = 'PT Damora Jaya Abadi';
    private const OWNER_EMAIL = 'owner@damora.test';
    private const SINCE = '2020-01-01';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('PayrollSettingSeeder tidak boleh dijalankan di produksi.');
        }

        $company = Company::where('name', self::COMPANY_NAME)->first();
        $owner = User::where('email', self::OWNER_EMAIL)->first();

        if ($company === null || $owner === null) {
            throw new RuntimeException('Jalankan CompanySeeder dan UserSeeder terlebih dahulu.');
        }

        if (! OvertimeRule::withoutGlobalScopes()->where('company_id', $company->id)->exists()) {
            (new OvertimeRule())->fill([
                'rounding_mode' => 'terdekat',
                'rounding_interval_minutes' => 15,
                'minimum_minutes' => 30,
                'effective_from' => self::SINCE,
            ])->forceFill(['company_id' => $company->id, 'created_by' => $owner->id])->save();
        }

        // jenis, aktif, interval, toleransi, jenis nominal, nominal
        $deductions = [
            ['terlambat', false, 15, 5, 'tetap', 0],
            ['izin_berlebih', true, null, 0, 'tetap', 100000],
            ['alpa', true, null, 0, 'persen_upah_harian', 100],
        ];

        foreach ($deductions as [$type, $active, $interval, $tolerance, $amountType, $amount]) {
            if (DeductionRule::withoutGlobalScopes()->where('company_id', $company->id)->where('rule_type', $type)->exists()) {
                continue;
            }

            (new DeductionRule())->fill([
                'rule_type' => $type,
                'is_active' => $active,
                'interval_minutes' => $interval,
                'tolerance_minutes' => $tolerance,
                'amount_type' => $amountType,
                'amount' => $amount,
                'effective_from' => self::SINCE,
            ])->forceFill(['company_id' => $company->id, 'created_by' => $owner->id])->save();
        }

        foreach (Employee::withoutGlobalScopes()->where('company_id', $company->id)->get() as $employee) {
            if (EmployeePayRate::withoutGlobalScopes()->where('employee_id', $employee->id)->exists()) {
                continue;
            }

            (new EmployeePayRate())->fill([
                'pay_method' => 'bulanan',
                'base_rate' => 5000000,
                'overtime_rate_per_hour' => 25000,
                'effective_from' => $employee->start_date->toDateString(),
            ])->forceFill(['company_id' => $company->id, 'employee_id' => $employee->id, 'effective_until' => null, 'created_by' => $owner->id])->save();
        }

        $this->command?->info('Pengaturan penggajian awal dibuat.');
    }
}
