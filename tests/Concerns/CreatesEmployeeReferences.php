<?php

namespace Tests\Concerns;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

trait CreatesEmployeeReferences
{
    protected function insertDepartment(Company $company, string $name = 'Keuangan'): int
    {
        return DB::table('departments')->insertGetId(['company_id' => $company->id, 'name' => $name]);
    }

    protected function insertDivision(Company $company, string $name = 'Operasional'): int
    {
        return DB::table('divisions')->insertGetId(['company_id' => $company->id, 'name' => $name]);
    }

    protected function insertPosition(Company $company, string $name = 'Operator', ?string $description = null): int
    {
        return DB::table('positions')->insertGetId(['company_id' => $company->id, 'name' => $name, 'description' => $description]);
    }

    protected function insertEmploymentStatus(Company $company, string $name = 'Kontrak', bool $hasEndDate = true): int
    {
        return DB::table('employment_statuses')->insertGetId(['company_id' => $company->id, 'name' => $name, 'has_end_date' => $hasEndDate]);
    }

    // Menghubungkan karyawan ke departemen, divisi, jabatan, atau status (kolom kunci tamu di employees)
    protected function setEmployeeReference(int $employeeId, string $column, ?int $value): void
    {
        DB::table('employees')->where('id', $employeeId)->update([$column => $value]);
    }
}
