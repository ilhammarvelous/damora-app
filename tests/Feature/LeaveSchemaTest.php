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

    public function test_leave_type_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');
        $insert = fn (array $o, $c = null) => DB::table('leave_types')->insert(array_merge([
            'company_id' => ($c ?? $company)->id, 'name' => 'Izin', 'category' => 'izin',
            'counts_toward_quota' => true, 'monthly_quota_days' => 3, 'is_paid' => true, 'requires_attachment' => false, 'is_active' => true,
        ], $o));

        $insert([]);

        $this->assertRejected(fn () => $insert(['name' => 'IZIN']));                                            // nama kembar tanpa memandang huruf besar kecil
        $insert(['name' => 'IZIN'], $other);                                                                   // perusahaan lain boleh
        $this->assertRejected(fn () => $insert(['name' => 'A', 'counts_toward_quota' => true, 'monthly_quota_days' => null]));
        $this->assertRejected(fn () => $insert(['name' => 'B', 'counts_toward_quota' => false, 'monthly_quota_days' => 2]));
        $this->assertRejected(fn () => $insert(['name' => 'C', 'monthly_quota_days' => 31.5]));
        $this->assertRejected(fn () => $insert(['name' => 'D', 'category' => 'libur']));
        $insert(['name' => 'E', 'counts_toward_quota' => false, 'monthly_quota_days' => null]);

        $this->assertSame(3, DB::table('leave_types')->count());
    }

    public function test_leave_requests_cannot_overlap_while_active(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $e1 = $this->insertEmployee($company, $owner, 'K001', active: true);
        $e2 = $this->insertEmployee($company, $owner, 'K002', active: true);
        $type = $this->makeLeaveType($company);
        $insert = fn (int $e, string $from, string $to, string $status) => $this->insertLeave($company, $e, $type->id, $from, $to, $status, $owner->id);

        $insert($e1, '2030-05-06', '2030-05-10', 'menunggu');

        $this->assertRejected(fn () => $insert($e1, '2030-05-10', '2030-05-12', 'disetujui')); // hari terakhir sama
        $insert($e1, '2030-05-11', '2030-05-12', 'disetujui');                                  // berurutan
        $insert($e1, '2030-05-06', '2030-05-10', 'dibatalkan');                                 // yang dibatalkan tidak menghalangi
        $insert($e1, '2030-05-06', '2030-05-10', 'ditolak');                                    // yang ditolak tidak menghalangi
        $insert($e2, '2030-05-06', '2030-05-10', 'menunggu');                                   // karyawan lain boleh

        $this->assertSame(5, DB::table('leave_requests')->count());
    }

    public function test_decided_request_needs_decider_and_time(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', active: true);
        $type = $this->makeLeaveType($company);

        $this->assertRejected(fn () => DB::table('leave_requests')->insert([
            'company_id' => $company->id, 'employee_id' => $employee, 'leave_type_id' => $type->id,
            'start_date' => '2030-05-06', 'end_date' => '2030-05-06', 'total_days' => 1, 'reason' => 'Uji',
            'status' => 'disetujui', 'requested_by' => $owner->id,
        ]));

        $this->insertLeave($company, $employee, $type->id, '2030-05-06', '2030-05-06', 'disetujui', $owner->id);
        $this->assertSame(1, DB::table('leave_requests')->count());
    }

    public function test_attendance_day_leave_status_and_request_go_together(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', active: true);
        $type = $this->makeLeaveType($company);
        $leave = $this->insertLeave($company, $employee, $type->id, '2030-05-06', '2030-05-06', 'disetujui', $owner->id);
        $insert = fn (string $date, string $status, ?int $leaveId) => DB::table('attendance_days')->insert([
            'company_id' => $company->id, 'employee_id' => $employee, 'work_date' => $date,
            'status' => $status, 'leave_request_id' => $leaveId, 'late_minutes' => 0,
        ]);

        $this->assertRejected(fn () => $insert('2030-05-06', 'izin', null));         // izin tanpa pengajuan
        $this->assertRejected(fn () => $insert('2030-05-06', 'tepat_waktu', $leave)); // pengajuan pada hari bukan izin

        $insert('2030-05-06', 'izin', $leave);
        $insert('2030-05-07', 'tepat_waktu', null);

        $this->assertSame(2, DB::table('attendance_days')->count());
    }
}
