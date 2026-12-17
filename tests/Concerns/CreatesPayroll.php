<?php

namespace Tests\Concerns;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

trait CreatesPayroll
{
    protected function insertPayRate(
        Company $company,
        int $employeeId,
        int $creatorId,
        string $from,
        ?string $until = null,
        int $base = 5000000,
        int $overtime = 25000,
        string $method = 'bulanan',
    ): int {
        return DB::table('employee_pay_rates')->insertGetId([
            'company_id' => $company->id,
            'employee_id' => $employeeId,
            'pay_method' => $method,
            'base_rate' => $base,
            'overtime_rate_per_hour' => $overtime,
            'effective_from' => $from,
            'effective_until' => $until,
            'created_by' => $creatorId,
        ]);
    }

    protected function insertOvertimeRule(Company $company, int $creatorId, string $from, string $mode = 'terdekat', int $interval = 15, int $minimum = 30): int
    {
        return DB::table('overtime_rules')->insertGetId([
            'company_id' => $company->id,
            'rounding_mode' => $mode,
            'rounding_interval_minutes' => $interval,
            'minimum_minutes' => $minimum,
            'effective_from' => $from,
            'created_by' => $creatorId,
        ]);
    }

    protected function insertDeductionRule(
        Company $company,
        int $creatorId,
        string $type,
        string $from,
        bool $active = true,
        string $amountType = 'tetap',
        int|float $amount = 100000,
        ?int $interval = null,
        int $tolerance = 0,
    ): int {
        return DB::table('deduction_rules')->insertGetId([
            'company_id' => $company->id,
            'rule_type' => $type,
            'is_active' => $active,
            'interval_minutes' => $interval,
            'tolerance_minutes' => $tolerance,
            'amount_type' => $amountType,
            'amount' => $amount,
            'effective_from' => $from,
            'created_by' => $creatorId,
        ]);
    }

    protected function insertPayrollPeriod(Company $company, string $from, string $to, string $status, int $userId): int
    {
        $final = $status === 'final';

        return DB::table('payroll_periods')->insertGetId([
            'company_id' => $company->id,
            'name' => 'Periode '.$from,
            'start_date' => $from,
            'end_date' => $to,
            'payment_date' => $to,
            'status' => $status,
            'finalized_by' => $final ? $userId : null,
            'finalized_at' => $final ? now() : null,
        ]);
    }
}
