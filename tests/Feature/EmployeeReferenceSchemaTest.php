<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesEmployeeReferences;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class EmployeeReferenceSchemaTest extends TestCase
{
    use CreatesEmployeeReferences;
    use CreatesTenants;
    use RefreshDatabase;

    // Basis data harus menolak; transaksi bersarang (savepoint) menjaga pengujian tetap berjalan
    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Basis data seharusnya menolak data ini.');
    }

    public function test_employee_references_accept_own_company_and_null_but_reject_other_company(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);

        $references = [
            'department_id' => [$this->insertDepartment($company), $this->insertDepartment($other)],
            'division_id' => [$this->insertDivision($company), $this->insertDivision($other)],
            'position_id' => [$this->insertPosition($company), $this->insertPosition($other)],
            'employment_status_id' => [$this->insertEmploymentStatus($company), $this->insertEmploymentStatus($other)],
        ];

        $this->assertNull(DB::table('employees')->where('id', $employee)->value('department_id')); // kosong diperbolehkan

        foreach ($references as $column => [$mine, $foreign]) {
            $this->setEmployeeReference($employee, $column, $mine);
            $this->assertSame($mine, (int) DB::table('employees')->where('id', $employee)->value($column));

            $this->assertRejected(fn () => $this->setEmployeeReference($employee, $column, $foreign));
            $this->assertSame($mine, (int) DB::table('employees')->where('id', $employee)->value($column));

            $this->setEmployeeReference($employee, $column, null);
        }
    }

    public function test_names_are_unique_per_company_ignoring_case_in_all_four_tables(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');

        foreach (['departments', 'divisions', 'positions', 'employment_statuses'] as $table) {
            DB::table($table)->insert(['company_id' => $company->id, 'name' => 'Nama']);

            $this->assertRejected(fn () => DB::table($table)->insert(['company_id' => $company->id, 'name' => 'NAMA']));

            DB::table($table)->insert(['company_id' => $other->id, 'name' => 'NAMA']); // perusahaan lain boleh
            $this->assertSame(2, DB::table($table)->count());
        }
    }

    public function test_a_used_reference_cannot_be_deleted_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);
        $department = $this->insertDepartment($company);
        $this->setEmployeeReference($employee, 'department_id', $department);

        $this->assertRejected(fn () => DB::table('departments')->where('id', $department)->delete());
        $this->assertDatabaseHas('departments', ['id' => $department]);
    }
}
