<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PayrollSchemaTest extends TestCase
{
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

    public function test_pay_rate_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $e1 = $this->insertEmployee($company, $owner, 'K001', true);
        $e2 = $this->insertEmployee($company, $owner, 'K002', true);
        $insert = fn (int $employee, array $o) => DB::table('employee_pay_rates')->insert(array_merge([
            'company_id' => $company->id, 'employee_id' => $employee, 'pay_method' => 'bulanan',
            'base_rate' => 5000000, 'overtime_rate_per_hour' => 25000,
            'effective_from' => '2026-01-01', 'effective_until' => '2026-01-31', 'created_by' => $owner->id,
        ], $o));

        $insert($e1, []);

        $this->assertRejected(fn () => $insert($e1, ['effective_from' => '2026-01-31', 'effective_until' => '2026-02-15'])); // tumpang tindih
        $insert($e1, ['effective_from' => '2026-02-01', 'effective_until' => null]);                                      // berurutan
        $this->assertRejected(fn () => $insert($e1, ['effective_from' => '2026-06-01', 'effective_until' => '2026-06-30'])); // di dalam rentang terbuka
        $insert($e2, []);                                                                                                  // karyawan lain boleh

        $this->assertRejected(fn () => $insert($e2, ['effective_from' => '2026-03-01', 'effective_until' => null, 'base_rate' => 5000000.50]));
        $this->assertRejected(fn () => $insert($e2, ['effective_from' => '2026-03-01', 'effective_until' => null, 'overtime_rate_per_hour' => 100.25]));
        $this->assertRejected(fn () => $insert($e2, ['effective_from' => '2026-03-01', 'effective_until' => null, 'base_rate' => -1]));
        $this->assertRejected(fn () => $insert($e2, ['effective_from' => '2026-03-01', 'effective_until' => null, 'pay_method' => 'tahunan']));
        $this->assertRejected(fn () => $insert($e2, ['effective_from' => '2026-03-01', 'effective_until' => '2026-02-01']));

        $this->assertSame(3, DB::table('employee_pay_rates')->count());
    }

    // public function test_overtime_rule_rules_are_enforced_by_the_database(): void
    // {
    //     $company = $this->createCompany('PT A');
    //     $other = $this->createCompany('PT B');
    //     $owner = $this->createOwner($company);
    //     $insert = fn (array $o, $c = null) => DB::table('overtime_rules')->insert(array_merge([
    //         'company_id' => ($c ?? $company)->id, 'rounding_mode' => 'terdekat', 'rounding_interval_minutes' => 15,
    //         'minimum_minutes' => 30, 'effective_from' => '2026-01-01', 'created_by' => $owner->id,
    //     ], $o));

    //     $insert([]);

    //     $this->assertRejected(fn () => $insert([]));                                      // tanggal berlaku kembar
    //     $insert([], $other);                                                              // perusahaan lain boleh
    //     $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'rounding_mode' => 'bulat']));
    //     $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'rounding_interval_minutes' => 0]));
    //     $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'minimum_minutes' => -1]));

    //     $this->assertSame(2, DB::table('overtime_rules')->count());
    // }

    public function test_deduction_rule_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $insert = fn (array $o) => DB::table('deduction_rules')->insert(array_merge([
            'company_id' => $company->id, 'rule_type' => 'alpa', 'is_active' => true, 'interval_minutes' => null,
            'tolerance_minutes' => 0, 'amount_type' => 'tetap', 'amount' => 100000, 'effective_from' => '2026-01-01', 'created_by' => $owner->id,
        ], $o));

        $insert([]);

        $this->assertRejected(fn () => $insert([]));                                                                      // jenis dan tanggal kembar
        $insert(['rule_type' => 'terlambat', 'interval_minutes' => 15, 'tolerance_minutes' => 5]);                        // terlambat boleh punya interval
        $this->assertRejected(fn () => $insert(['rule_type' => 'terlambat', 'effective_from' => '2026-02-01']));          // terlambat wajib interval
        $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'interval_minutes' => 15]));            // alpa tidak boleh punya interval
        $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'tolerance_minutes' => 5]));            // alpa tidak boleh punya toleransi
        $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'amount' => 100.5]));                   // nominal tetap harus bulat
        $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'amount_type' => 'persen_upah_harian', 'amount' => 100.01]));
        $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'amount' => -1]));
        $this->assertRejected(fn () => $insert(['effective_from' => '2026-02-01', 'rule_type' => 'bolos']));
        $insert(['effective_from' => '2026-02-01', 'amount_type' => 'persen_upah_harian', 'amount' => 12.5]);

        $this->assertSame(3, DB::table('deduction_rules')->count());
    }
}
