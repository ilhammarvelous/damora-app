<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LeaveTypeTest extends TestCase
{
    use CreatesLeaves;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge(['name' => 'Cuti Melahirkan', 'days' => 30], $override);
    }

    private function store(array $override = [])
    {
        return $this->actingAs($this->owner)->post(route('leave-types.store'), $this->payload($override));
    }

    private function update(int $id, array $override = [])
    {
        return $this->actingAs($this->owner)->put(route('leave-types.update', $id), $this->payload($override));
    }

    /** @return array<string, mixed> */
    private function props(array $query = []): array
    {
        return $this->actingAs($this->owner)->get(route('leave-types.index', $query))->viewData('page')['props'];
    }

    public function test_owner_creates_a_type_with_audit_and_normalized_name(): void
    {
        $this->store(['name' => '  Cuti   Melahirkan '])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Jenis cuti berhasil ditambahkan.');

        $row = DB::table('leave_types')->first();
        $this->assertSame('Cuti Melahirkan', $row->name);
        $this->assertSame(30, (int) $row->days);
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveType', 'entity_id' => $row->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);

        $other = $this->createCompany('PT B');
        $this->store(['name' => 'Cuti Lahir', 'company_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($this->company->id, DB::table('leave_types')->where('name', 'Cuti Lahir')->value('company_id'));
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->store(['name' => ''])->assertSessionHasErrors('name');
        $this->store(['name' => str_repeat('a', 61)])->assertSessionHasErrors('name');
        $this->store(['days' => null])->assertSessionHasErrors('days');
        $this->store(['days' => 0])->assertSessionHasErrors('days');
        $this->store(['days' => 366])->assertSessionHasErrors('days');
        $this->store(['days' => 'abc'])->assertSessionHasErrors('days');
        $this->store(['days' => 1.5])->assertSessionHasErrors('days');

        $this->assertDatabaseCount('leave_types', 0);
    }

    public function test_name_is_unique_per_company_ignoring_case(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $this->store(['name' => 'CUTI melahirkan'])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('leave_types', 1);

        $other = $this->createCompany('PT B');
        $this->actingAs($this->createOwner($other, 'owner@b.test'))->post(route('leave-types.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leave_types', 2);

        $id = (int) DB::table('leave_types')->where('company_id', $this->company->id)->value('id');
        $this->update($id, ['name' => 'Cuti Melahirkan', 'days' => 40])->assertSessionHasNoErrors(); // nama sendiri tidak dianggap duplikat
    }

    public function test_update_changes_data_with_audit_and_keeps_request_history(): void
    {
        $type = $this->makeLeaveType($this->company, 'Cuti Lama', 5);
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $leave = $this->insertLeave($this->company, $employee, $type->id, '2030-04-29', '2030-04-30');

        $this->update($type->id, ['name' => 'Cuti Baru', 'days' => 8])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Jenis cuti berhasil diperbarui.');

        $this->assertSame('Cuti Baru', DB::table('leave_types')->where('id', $type->id)->value('name'));
        $this->assertSame('Cuti Lama', DB::table('leave_requests')->where('id', $leave)->value('absence_label')); // riwayat tidak berubah
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveType', 'entity_id' => $type->id, 'action' => 'ubah']);

        $audits = DB::table('audit_logs')->where('action', 'ubah')->count();
        $this->update($type->id, ['name' => 'Cuti Baru', 'days' => 8])->assertSessionHasNoErrors();
        $this->assertSame($audits, DB::table('audit_logs')->where('action', 'ubah')->count()); // tanpa perubahan tidak diaudit
    }

    public function test_unused_type_can_be_deleted_but_a_used_one_cannot(): void
    {
        $free = $this->makeLeaveType($this->company, 'Cuti Kosong', 3);
        $used = $this->makeLeaveType($this->company, 'Cuti Terpakai', 3);
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->insertLeave($this->company, $employee, $used->id, '2030-04-29', '2030-04-30', 'ditolak');

        $this->actingAs($this->owner)->delete(route('leave-types.destroy', $free->id))->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Jenis cuti berhasil dihapus.');
        $this->assertDatabaseMissing('leave_types', ['id' => $free->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveType', 'entity_id' => $free->id, 'action' => 'hapus']);

        $this->actingAs($this->owner)->delete(route('leave-types.destroy', $used->id))->assertSessionHasErrors('leave_type');
        $this->assertDatabaseHas('leave_types', ['id' => $used->id]);
    }

    public function test_owner_updates_the_company_leave_settings(): void
    {
        $this->actingAs($this->owner)->put(route('leave-settings.update'), ['annual_leave_days' => 14, 'monthly_izin_quota_days' => 2.5])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengaturan izin dan cuti berhasil disimpan.');

        $row = DB::table('companies')->where('id', $this->company->id)->first();
        $this->assertSame(14, (int) $row->annual_leave_days);
        $this->assertSame(2.5, (float) $row->monthly_izin_quota_days);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Company', 'entity_id' => $this->company->id, 'action' => 'ubah']);

        $this->actingAs($this->owner)->put(route('leave-settings.update'), ['annual_leave_days' => 14, 'monthly_izin_quota_days' => ''])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('companies')->where('id', $this->company->id)->value('monthly_izin_quota_days')); // kosong = tanpa batas

        $audits = DB::table('audit_logs')->where('entity_type', 'Company')->count();
        $this->actingAs($this->owner)->put(route('leave-settings.update'), ['annual_leave_days' => 14, 'monthly_izin_quota_days' => null])->assertSessionHasNoErrors();
        $this->assertSame($audits, DB::table('audit_logs')->where('entity_type', 'Company')->count());

        foreach ([['annual_leave_days' => null], ['annual_leave_days' => -1], ['annual_leave_days' => 366], ['annual_leave_days' => 'abc'], ['annual_leave_days' => 12, 'monthly_izin_quota_days' => 32], ['annual_leave_days' => 12, 'monthly_izin_quota_days' => 1.25]] as $input) {
            $this->actingAs($this->owner)->put(route('leave-settings.update'), $input)->assertSessionHasErrors();
        }

        $this->assertSame(14, (int) DB::table('companies')->where('id', $this->company->id)->value('annual_leave_days'));
    }

    public function test_index_lists_own_types_with_search_sort_and_delete_state(): void
    {
        $a = $this->makeLeaveType($this->company, 'Cuti Alpha', 30);
        $b = $this->makeLeaveType($this->company, 'Cuti Bravo', 5);
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->insertLeave($this->company, $employee, $b->id, '2030-04-29', '2030-04-30');

        $other = $this->createCompany('PT B');
        $this->makeLeaveType($other, 'Milik B', 9);

        $names = fn (array $query) => collect($this->props($query)['types']['data'])->pluck('name')->all();

        $this->assertSame(['Cuti Alpha', 'Cuti Bravo'], $names([]));
        $this->assertSame(['Cuti Bravo', 'Cuti Alpha'], $names(['sort' => 'name', 'dir' => 'desc']));
        $this->assertSame(['Cuti Bravo', 'Cuti Alpha'], $names(['sort' => 'days', 'dir' => 'asc']));
        $this->assertSame(['Cuti Alpha', 'Cuti Bravo'], $names(['sort' => 'days', 'dir' => 'desc']));
        $this->assertSame(['Cuti Alpha', 'Cuti Bravo'], $names(['sort' => 'bukan-kolom', 'dir' => 'sideways'])); // nilai asing kembali ke bawaan
        $this->assertSame(['Cuti Bravo'], $names(['search' => 'brav']));

        $props = $this->props();
        $rows = collect($props['types']['data'])->keyBy('name');
        $this->assertTrue($rows['Cuti Alpha']['can_delete']);
        $this->assertFalse($rows['Cuti Bravo']['can_delete']);
        $this->assertSame(1, $rows['Cuti Bravo']['requests_count']);
        $this->assertStringContainsString('sudah dipakai 1 pengajuan', $rows['Cuti Bravo']['delete_blocked_reason']);
        $this->assertSame(12, $props['settings']['annual_leave_days']);
        $this->assertSame(3.0, $props['settings']['monthly_izin_quota_days']);
        $this->assertSame(['sort' => 'name', 'dir' => 'asc', 'per_page' => 10], collect($props['filters'])->only(['sort', 'dir', 'per_page'])->all());
        $this->assertSame($a->id, $props['types']['data'][0]['id']);
    }

    public function test_employee_role_guest_and_other_company_cannot_use_the_endpoints(): void
    {
        $type = $this->makeLeaveType($this->company);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('leave-types.index'))->assertForbidden();
        $this->actingAs($user)->post(route('leave-types.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->put(route('leave-types.update', $type->id), $this->payload())->assertForbidden();
        $this->actingAs($user)->delete(route('leave-types.destroy', $type->id))->assertForbidden();
        $this->actingAs($user)->put(route('leave-settings.update'), ['annual_leave_days' => 20])->assertForbidden();

        auth()->logout();
        $this->get(route('leave-types.index'))->assertRedirect();

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->actingAs($otherOwner)->put(route('leave-types.update', $type->id), $this->payload())->assertNotFound();
        $this->actingAs($otherOwner)->delete(route('leave-types.destroy', $type->id))->assertNotFound();

        $this->assertDatabaseHas('leave_types', ['id' => $type->id, 'name' => 'Cuti Tahunan']);
        $this->assertSame(12, (int) DB::table('companies')->where('id', $this->company->id)->value('annual_leave_days'));
    }
}
