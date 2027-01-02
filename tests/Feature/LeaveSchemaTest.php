<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LeaveSchemaTest extends TestCase
{
    use CreatesLeaves;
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

    public function test_leave_request_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);
        $colleague = $this->insertEmployee($company, $owner, 'K002', true);
        $type = $this->makeLeaveType($company);

        $row = fn (array $override = []) => array_merge([
            'company_id' => $company->id, 'employee_id' => $employee, 'kind' => 'cuti', 'leave_type_id' => $type->id,
            'absence_label' => 'Cuti Tahunan', 'start_date' => '2030-04-29', 'end_date' => '2030-05-03', 'total_days' => 5,
            'status' => 'menunggu', 'requested_by' => $owner->id,
        ], $override);
        $insert = fn (array $override = []) => DB::table('leave_requests')->insert($row($override));
        $decided = ['decided_by' => $owner->id, 'decided_at' => now()];

        $insert();                                                                                                        // valid

        $this->assertRejected(fn () => $insert(['kind' => 'sakit']));
        $this->assertRejected(fn () => $insert(['leave_type_id' => null, 'start_date' => '2031-01-06', 'end_date' => '2031-01-07'])); // cuti wajib berjenis
        $this->assertRejected(fn () => $insert(['kind' => 'izin', 'start_date' => '2031-01-06', 'end_date' => '2031-01-07']));        // izin tidak punya jenis master
        $this->assertRejected(fn () => $insert(['status' => 'aneh', 'start_date' => '2031-01-06', 'end_date' => '2031-01-07']));
        $this->assertRejected(fn () => $insert(['start_date' => '2031-01-08', 'end_date' => '2031-01-07']));
        $this->assertRejected(fn () => $insert(['total_days' => 0, 'start_date' => '2031-01-06', 'end_date' => '2031-01-07']));
        $this->assertRejected(fn () => $insert(['status' => 'disetujui', 'start_date' => '2031-01-06', 'end_date' => '2031-01-07'])); // keputusan tanpa pemutus
        $this->assertRejected(fn () => $insert($decided + ['start_date' => '2031-01-06', 'end_date' => '2031-01-07']));                // menunggu tetapi sudah ada pemutus

        $this->assertRejected(fn () => $insert(['start_date' => '2030-05-03', 'end_date' => '2030-05-06']));              // bertumpuk dengan pengajuan aktif
        $insert(['start_date' => '2030-05-04', 'end_date' => '2030-05-05']);                                                // menempel: boleh
        $insert($decided + ['status' => 'ditolak', 'start_date' => '2030-04-29', 'end_date' => '2030-05-03']);              // ditolak tidak menghalangi
        $insert(['status' => 'dibatalkan', 'start_date' => '2030-04-29', 'end_date' => '2030-05-03']);                      // dibatalkan tidak menghalangi
        $insert(['employee_id' => $colleague]);                                                                             // karyawan lain, tanggal sama

        $this->assertSame(5, DB::table('leave_requests')->count());

        $id = (int) DB::table('leave_requests')->value('id');
        DB::table('leave_request_events')->insert(['leave_request_id' => $id, 'user_id' => $owner->id, 'action' => 'submit']);
        $this->assertRejected(fn () => DB::table('leave_request_events')->insert(['leave_request_id' => $id, 'user_id' => $owner->id, 'action' => 'aneh']));
    }

    public function test_type_and_setting_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);

        $this->makeLeaveType($company, 'Cuti Lahir', 30);
        $this->makeLeaveType($other, 'cuti lahir', 30);                                                                    // perusahaan lain boleh sama
        $this->assertRejected(fn () => $this->makeLeaveType($company, 'CUTI LAHIR', 10));                                    // nama kembar (tanpa membedakan huruf)
        $this->assertRejected(fn () => $this->makeLeaveType($company, 'Nol Hari', 0));
        $this->assertRejected(fn () => $this->makeLeaveType($company, 'Terlalu Lama', 366));

        $this->assertRejected(fn () => DB::table('employees')->where('id', $employee)->update(['annual_leave_days' => -1]));
        $this->assertRejected(fn () => DB::table('employees')->where('id', $employee)->update(['annual_leave_days' => 366]));
        DB::table('employees')->where('id', $employee)->update(['annual_leave_days' => 0]);
        DB::table('employees')->where('id', $employee)->update(['annual_leave_days' => null]);

        $this->assertRejected(fn () => DB::table('companies')->where('id', $company->id)->update(['annual_leave_days' => 366]));
        $this->assertRejected(fn () => DB::table('companies')->where('id', $company->id)->update(['monthly_izin_quota_days' => 32]));
        DB::table('companies')->where('id', $company->id)->update(['monthly_izin_quota_days' => null]);

        $this->assertSame(12, (int) DB::table('companies')->where('id', $other->id)->value('annual_leave_days'));
    }
}
