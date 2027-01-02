<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LeaveBalanceTest extends TestCase
{
    use CreatesLeaves;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private LeaveType $type;
    private int $k1;
    private int $k2;
    private int $k3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        DB::table('companies')->where('id', $this->company->id)->update(['timezone' => 'Asia/Jakarta']);
        $this->company->refresh();
        $this->owner = $this->createOwner($this->company);
        $this->type = $this->makeLeaveType($this->company, 'Cuti Tahunan', 12);
        $this->k1 = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->k2 = $this->insertEmployee($this->company, $this->owner, 'K002', true);
        $this->k3 = $this->insertEmployee($this->company, $this->owner, 'K003', true);

        // K001: cuti disetujui 5 hari. K002: izin disetujui, cuti diajukan, dan cuti dibatalkan (tidak dihitung). K003: cuti lintas tahun.
        $a = $this->insertLeave($this->company, $this->k1, $this->type->id, '2030-04-29', '2030-05-03', 'disetujui');
        $this->markLeaveDays($this->company, $a, $this->k1, ['2030-04-29', '2030-04-30', '2030-05-01', '2030-05-02', '2030-05-03']);
        $b = $this->insertLeave($this->company, $this->k2, 0, '2030-05-06', '2030-05-07', 'disetujui', null, 'izin', 'Sakit');
        $this->markLeaveDays($this->company, $b, $this->k2, ['2030-05-06', '2030-05-07']);
        $this->insertLeave($this->company, $this->k2, $this->type->id, '2030-06-03', '2030-06-04', 'menunggu');
        $this->insertLeave($this->company, $this->k2, $this->type->id, '2030-07-01', '2030-07-02', 'dibatalkan');
        $c = $this->insertLeave($this->company, $this->k3, $this->type->id, '2030-12-30', '2031-01-02', 'disetujui');
        $this->markLeaveDays($this->company, $c, $this->k3, ['2030-12-30', '2030-12-31', '2031-01-01', '2031-01-02']);
    }

    /** @return array<string, mixed> */
    private function props(array $query = []): array
    {
        return $this->actingAs($this->owner)->get(route('leave-balance.index', $query))->viewData('page')['props'];
    }

    /** @return array<string, array<string, mixed>> */
    private function rows(array $query = []): array
    {
        return collect($this->props($query)['rows']['data'])->keyBy('employee_code')->all();
    }

    public function test_balance_counts_only_approved_cuti_per_calendar_year(): void
    {
        $props = $this->props(['year' => 2030]);
        $rows = collect($props['rows']['data'])->keyBy('employee_code');

        $this->assertSame(12, $props['default_entitlement']);
        $this->assertSame(['K001', 'K002', 'K003'], $rows->keys()->all());
        // $this->assertSame([12, false, 5, 7, 0], [$rows['K001']['entitlement'], $rows['K001']['is_custom'], $rows['K001']['taken'], $rows['K001']['remaining'], $rows['K001']['extra']]);
        // $this->assertSame([12, 0, 12], [$rows['K002']['entitlement'], $rows['K002']['taken'], $rows['K002']['remaining']]);   // izin, diajukan, dan dibatalkan tidak dihitung
        // $this->assertSame([2, 10], [$rows['K003']['taken'], $rows['K003']['remaining']]);
        $this->assertSame([12, false, 5, 7], [$rows['K001']['entitlement'], $rows['K001']['is_custom'], $rows['K001']['taken'], $rows['K001']['remaining']]);
        $this->assertSame([12, 0, 12], [$rows['K002']['entitlement'], $rows['K002']['taken'], $rows['K002']['remaining']]);   // izin, diajukan, dan dibatalkan tidak dihitung
        $this->assertSame([4, 8], [$rows['K003']['taken'], $rows['K003']['remaining']]);                                        // cuti lintas tahun dihitung penuh di tahun mulainya                                       // dua hari jatuh di 2030

        $next = $this->rows(['year' => 2031]);
        $this->assertSame([0, 0], [$next['K001']['taken'], $next['K003']['taken']]);                                           // Januari 2031 tidak dihitung ulang                                          // dua hari lainnya di 2031
        $this->assertSame(2030, $props['filters']['year']);

        $now = (int) now('Asia/Jakarta')->format('Y');
        foreach ([[], ['year' => 'abc'], ['year' => 1999], ['year' => 2100]] as $query) {
            $this->assertSame($now, $this->props($query)['filters']['year']);
        }
        $this->assertContains($now, $this->props()['years']);
    }

    public function test_custom_entitlement_overrides_the_default_and_extra_days_are_shown(): void
    {
        DB::table('employees')->where('id', $this->k2)->update(['annual_leave_days' => 15]);
        DB::table('employees')->where('id', $this->k1)->update(['annual_leave_days' => 3]);   // 5 hari diambil: 2 hari di atas hak

        $rows = $this->rows(['year' => 2030]);

        $this->assertSame([15, true, 15], [$rows['K002']['entitlement'], $rows['K002']['is_custom'], $rows['K002']['remaining']]);
        // $this->assertSame([3, true, 5, 0, 2], [$rows['K001']['entitlement'], $rows['K001']['is_custom'], $rows['K001']['taken'], $rows['K001']['remaining'], $rows['K001']['extra']]);
        $this->assertSame([3, true, 5, -2], [$rows['K001']['entitlement'], $rows['K001']['is_custom'], $rows['K001']['taken'], $rows['K001']['remaining']]);
        $this->assertSame([12, false], [$rows['K003']['entitlement'], $rows['K003']['is_custom']]);

        DB::table('companies')->where('id', $this->company->id)->update(['annual_leave_days' => 10]); // bawaan berubah: hanya yang tanpa hak khusus
        $rows = $this->rows(['year' => 2030]);
        $this->assertSame([3, 15, 10], [$rows['K001']['entitlement'], $rows['K002']['entitlement'], $rows['K003']['entitlement']]);
        $this->assertSame(10, $this->props()['default_entitlement']);
    }

    public function test_inactive_employees_appear_only_when_they_have_leave_in_the_year(): void
    {
        $gone = $this->insertEmployee($this->company, $this->owner, 'K004', false);
        $this->insertEmployee($this->company, $this->owner, 'K005', false);
        $id = $this->insertLeave($this->company, $gone, $this->type->id, '2030-08-05', '2030-08-05', 'disetujui');
        $this->markLeaveDays($this->company, $id, $gone, ['2030-08-05']);

        $rows = $this->rows(['year' => 2030]);
        $this->assertSame(['K001', 'K002', 'K003', 'K004'], array_keys($rows));
        $this->assertFalse($rows['K004']['is_active']);
        $this->assertSame(1, $rows['K004']['taken']);
        $this->assertArrayNotHasKey('K004', $this->rows(['year' => 2031]));
    }

    public function test_balance_supports_search_and_sorting(): void
    {
        $codes = fn (array $query) => collect($this->props($query + ['year' => 2030])['rows']['data'])->pluck('employee_code')->all();

        $this->assertSame(['K003'], $codes(['search' => 'k003']));
        $this->assertSame(['K001'], $codes(['search' => 'Karyawan K001']));
        $this->assertSame([], $codes(['search' => 'tidak ada']));

        $this->assertSame(['K003', 'K002', 'K001'], $codes(['sort' => 'name', 'dir' => 'desc']));
        $this->assertSame(['K001', 'K003', 'K002'], $codes(['sort' => 'taken', 'dir' => 'desc']));
        $this->assertSame(['K002', 'K003', 'K001'], $codes(['sort' => 'taken', 'dir' => 'asc']));
        $this->assertSame(['K001', 'K003', 'K002'], $codes(['sort' => 'remaining', 'dir' => 'asc']));
        $this->assertSame(['K001', 'K002', 'K003'], $codes(['sort' => 'bukan-kolom', 'dir' => 'sideways']));

        DB::table('employees')->where('id', $this->k2)->update(['annual_leave_days' => 20]);
        $this->assertSame(['K002', 'K003', 'K001'], $codes(['sort' => 'entitlement', 'dir' => 'desc']));
        $this->assertSame(10, $this->props(['per_page' => 7])['filters']['per_page']);
    }

    public function test_owner_sets_and_resets_an_employee_entitlement_with_audit(): void
    {
        $put = fn (int $employee, mixed $days) => $this->actingAs($this->owner)->put(route('leave-balance.update', $employee), ['annual_leave_days' => $days]);

        $put($this->k1, 20)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Hak cuti Karyawan K001 diatur menjadi 20 hari per tahun.');
        $this->assertSame(20, (int) DB::table('employees')->where('id', $this->k1)->value('annual_leave_days'));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $this->k1, 'action' => 'ubah', 'actor_user_id' => $this->owner->id]);
        $this->assertSame(20, $this->rows(['year' => 2030])['K001']['entitlement']);

        $audits = DB::table('audit_logs')->where('entity_type', 'Employee')->count();
        $put($this->k1, 20)->assertSessionHasNoErrors();                                                     // tanpa perubahan
        $this->assertSame($audits, DB::table('audit_logs')->where('entity_type', 'Employee')->count());

        $put($this->k1, 0)->assertSessionHasNoErrors();                                                       // nol hari diperbolehkan
        $this->assertSame(0, (int) DB::table('employees')->where('id', $this->k1)->value('annual_leave_days'));

        $put($this->k1, '')->assertSessionHasNoErrors()->assertSessionHas('success', 'Hak cuti Karyawan K001 kembali mengikuti bawaan perusahaan.');
        $this->assertNull(DB::table('employees')->where('id', $this->k1)->value('annual_leave_days'));
        $this->assertFalse($this->rows(['year' => 2030])['K001']['is_custom']);

        foreach ([-1, 366, 'abc', 1.5] as $invalid) {
            $put($this->k1, $invalid)->assertSessionHasErrors('annual_leave_days');
        }

        $this->assertNull(DB::table('employees')->where('id', $this->k1)->value('annual_leave_days'));
    }

    public function test_employee_role_guest_and_other_company_cannot_use_the_endpoints(): void
    {
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $this->actingAs($user)->get(route('leave-balance.index'))->assertForbidden();
        $this->actingAs($user)->put(route('leave-balance.update', $this->k1), ['annual_leave_days' => 30])->assertForbidden();

        auth()->logout();
        $this->get(route('leave-balance.index'))->assertRedirect();

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);

        $this->actingAs($otherOwner)->put(route('leave-balance.update', $this->k1), ['annual_leave_days' => 30])->assertNotFound();
        $this->assertNull(DB::table('employees')->where('id', $this->k1)->value('annual_leave_days'));

        // Daftar hanya memuat karyawan perusahaan sendiri
        $codes = collect($this->actingAs($otherOwner)->get(route('leave-balance.index'))->viewData('page')['props']['rows']['data'])->pluck('id')->all();
        $this->assertSame([$foreign], $codes);
    }

    public function test_a_cuti_crossing_the_new_year_counts_fully_in_its_start_year_and_the_balance_can_go_negative(): void
    {
        $suki = $this->insertEmployee($this->company, $this->owner, 'K004', true);
        $andi = $this->insertEmployee($this->company, $this->owner, 'K005', true);
        $danu = $this->insertEmployee($this->company, $this->owner, 'K006', true);

        $approved = function (int $employee, string $from, string $to, int $days) {
            $id = $this->insertLeave($this->company, $employee, $this->type->id, $from, $to, 'disetujui');
            DB::table('leave_requests')->where('id', $id)->update(['total_days' => $days]); // hari kerja hasil perhitungan saat disetujui
        };

        $approved($suki, '2030-12-30', '2031-01-04', 5);
        $approved($andi, '2030-12-30', '2031-01-24', 22);
        $approved($danu, '2030-12-31', '2031-01-08', 9);
        $approved($danu, '2030-12-20', '2030-12-26', 7);

        $rows = $this->rows(['year' => 2030]);

        $this->assertSame([5, 7], [$rows['K004']['taken'], $rows['K004']['remaining']]);
        $this->assertSame([22, -10], [$rows['K005']['taken'], $rows['K005']['remaining']]);
        $this->assertSame([16, -4], [$rows['K006']['taken'], $rows['K006']['remaining']]);   // 9 + 7

        $next = $this->rows(['year' => 2031]);
        $this->assertSame([0, 0, 0], [$next['K004']['taken'], $next['K005']['taken'], $next['K006']['taken']]);
        $this->assertSame(12, $next['K004']['remaining']);
    }
}
