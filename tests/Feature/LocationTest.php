<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use CreatesLocations;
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
        return array_merge([
            'name' => 'Kantor Pusat',
            'gps_mode' => 'atur_lokasi',
            'landmark' => 'Depan Indomaret',
            'address' => 'Jl. Contoh No. 1',
            'latitude' => -7.257472,
            'longitude' => 112.752088,
            'radius_m' => 50,
        ], $override);
    }

    private function store(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('locations.store'), $payload);
    }

    private function update(int $id, array $payload)
    {
        return $this->actingAs($this->owner)->put(route('locations.update', $id), $payload);
    }

    public function test_owner_can_create_set_location_with_audit(): void
    {
        $this->store($this->payload(['name' => '  Kantor   Pusat ']))
            ->assertRedirect(route('locations.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('locations', [
            'company_id' => $this->company->id, 'name' => 'Kantor Pusat', 'gps_mode' => 'atur_lokasi',
            'landmark' => 'Depan Indomaret', 'address' => 'Jl. Contoh No. 1',
            'latitude' => '-7.257472', 'longitude' => '112.752088', 'radius_m' => 50, 'is_active' => true,
        ]);
        $id = DB::table('locations')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Location', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_flexible_office_needs_only_a_name_and_ignores_location_input(): void
    {
        $this->store(['name' => 'FLEKSIBEL/WFH', 'gps_mode' => 'fleksibel'])->assertRedirect()->assertSessionHasNoErrors();

        // Isian lokasi apa pun (bahkan yang tidak valid) diabaikan pada mode Fleksibel
        $this->store($this->payload(['name' => 'WFH Kedua', 'gps_mode' => 'fleksibel', 'latitude' => 999, 'longitude' => 'abc', 'radius_m' => 1, 'address' => 'x', 'landmark' => 'y']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, DB::table('locations')->where('gps_mode', 'fleksibel')->whereNull('latitude')->whereNull('longitude')
            ->whereNull('radius_m')->whereNull('address')->whereNull('landmark')->count());
    }

    public function test_invalid_input_is_rejected(): void
    {
        $post = fn (array $override) => $this->store($this->payload($override));

        $post(['name' => ''])->assertSessionHasErrors('name');
        $post(['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $post(['gps_mode' => 'bebas'])->assertSessionHasErrors('gps_mode');
        $post(['latitude' => null])->assertSessionHasErrors('latitude');
        $post(['longitude' => null])->assertSessionHasErrors('longitude');
        $post(['radius_m' => null])->assertSessionHasErrors('radius_m');
        $post(['latitude' => 120])->assertSessionHasErrors('latitude');
        $post(['longitude' => 200])->assertSessionHasErrors('longitude');
        $post(['latitude' => 'abc'])->assertSessionHasErrors('latitude');
        $post(['latitude' => '-7.2574721'])->assertSessionHasErrors('latitude');
        $post(['radius_m' => 5])->assertSessionHasErrors('radius_m');
        $post(['radius_m' => 1001])->assertSessionHasErrors('radius_m');
        $post(['address' => str_repeat('a', 501)])->assertSessionHasErrors('address');
        $post(['landmark' => str_repeat('a', 501)])->assertSessionHasErrors('landmark');

        $this->assertDatabaseCount('locations', 0);
    }

    public function test_name_is_unique_per_company_ignoring_case(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertLocation($this->company, 'Kantor Pusat');

        $this->store($this->payload(['name' => 'kantor pusat']))->assertSessionHasErrors('name');
        $this->actingAs($otherOwner)->post(route('locations.store'), $this->payload(['name' => 'Kantor Pusat']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('locations', 2);
    }

    public function test_company_and_status_from_input_are_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store($this->payload(['company_id' => $other->id, 'is_active' => false]))->assertRedirect();

        $this->assertDatabaseHas('locations', ['company_id' => $this->company->id, 'is_active' => true]);
        $this->assertDatabaseMissing('locations', ['company_id' => $other->id]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertLocation($this->company);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('locations.index'))->assertForbidden();
        $this->actingAs($user)->post(route('locations.store'), $this->payload(['name' => 'Baru']))->assertForbidden();
        $this->actingAs($user)->put(route('locations.update', $id), $this->payload())->assertForbidden();
        $this->actingAs($user)->patch(route('locations.status', $id), ['is_active' => false])->assertForbidden();
        $this->actingAs($user)->delete(route('locations.destroy', $id))->assertForbidden();
        $this->assertDatabaseCount('locations', 1);

        auth()->logout();
        $this->get(route('locations.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_location(): void
    {
        $other = $this->createCompany('PT B');
        $id = $this->insertLocation($other, 'Milik B');

        $this->update($id, $this->payload(['name' => 'Dibajak']))->assertNotFound();
        $this->actingAs($this->owner)->patch(route('locations.status', $id), ['is_active' => false])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('locations.destroy', $id))->assertNotFound();

        $this->assertDatabaseHas('locations', ['id' => $id, 'name' => 'Milik B', 'is_active' => true]);
    }

    public function test_owner_can_update_and_switch_modes(): void
    {
        $id = $this->insertLocation($this->company, 'Kantor A');
        $this->insertLocation($this->company, 'Kantor B');

        $this->update($id, $this->payload(['name' => 'Kantor Baru', 'radius_m' => 80]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $id, 'name' => 'Kantor Baru', 'radius_m' => 80]);
        $log = DB::table('audit_logs')->where('entity_type', 'Location')->where('entity_id', $id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Kantor Baru', $log->new_value);

        // Atur Lokasi menjadi Fleksibel: titik, radius, alamat, dan patokan dikosongkan
        $this->update($id, ['name' => 'Kantor Baru', 'gps_mode' => 'fleksibel'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $id, 'gps_mode' => 'fleksibel', 'latitude' => null, 'longitude' => null, 'radius_m' => null, 'address' => null, 'landmark' => null]);

        // Kembali ke Atur Lokasi wajib mengisi titik dan radius
        $this->update($id, ['name' => 'Kantor Baru', 'gps_mode' => 'atur_lokasi'])->assertSessionHasErrors(['latitude', 'longitude', 'radius_m']);
        $this->update($id, $this->payload(['name' => 'Kantor Baru']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $id, 'gps_mode' => 'atur_lokasi', 'radius_m' => 50]);

        // Nama milik kantor lain ditolak, nama sendiri boleh
        $this->update($id, $this->payload(['name' => 'kantor b']))->assertSessionHasErrors('name');
    }

    // public function test_unchanged_update_does_not_write_audit(): void
    // {
    //     $id = $this->insertLocation($this->company, 'Kantor A');

    //     $this->update($id, $this->payload(['name' => 'Kantor A', 'landmark' => 'Depan toko', 'address' => 'Jl. Contoh 1']))
    //         ->assertRedirect()->assertSessionHasNoErrors();

    //     $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Location', 'entity_id' => $id, 'action' => 'ubah']);
    // }

    public function test_unchanged_update_does_not_write_audit(): void
    {
        $id = $this->insertLocation($this->company, 'Kantor A');
        $row = DB::table('locations')->where('id', $id)->first();

        $this->update($id, [
            'name' => $row->name,
            'gps_mode' => $row->gps_mode,
            'landmark' => $row->landmark,
            'address' => $row->address,
            'latitude' => $row->latitude,
            'longitude' => $row->longitude,
            'radius_m' => $row->radius_m,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Location', 'entity_id' => $id, 'action' => 'ubah']);
    }

    public function test_owner_can_deactivate_and_reactivate(): void
    {
        $id = $this->insertLocation($this->company);

        $this->actingAs($this->owner)->patch(route('locations.status', $id), ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('locations', ['id' => $id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Location', 'entity_id' => $id, 'action' => 'nonaktifkan']);

        $this->actingAs($this->owner)->patch(route('locations.status', $id), ['is_active' => true])->assertRedirect();
        $this->assertDatabaseHas('locations', ['id' => $id, 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Location', 'entity_id' => $id, 'action' => 'aktifkan']);
    }

    public function test_empty_unused_location_can_be_deleted_and_is_audited(): void
    {
        $id = $this->insertLocation($this->company, 'Kantor Salah');

        $this->actingAs($this->owner)->delete(route('locations.destroy', $id))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('locations', ['id' => $id]);
        $log = DB::table('audit_logs')->where('entity_type', 'Location')->where('entity_id', $id)->where('action', 'hapus')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Kantor Salah', $log->old_value);
    }

    public function test_location_with_employees_or_attendance_cannot_be_deleted(): void
    {
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $withEmployee = $this->insertLocation($this->company, 'Punya Karyawan');
        $this->placeEmployee($this->company, $withEmployee, $employee, $this->owner->id);

        $withLog = $this->insertLocation($this->company, 'Pernah Dipakai');
        $this->insertAttendanceLog($this->company, $employee, $withLog);

        $this->actingAs($this->owner)->delete(route('locations.destroy', $withEmployee))->assertSessionHasErrors('location');
        $this->actingAs($this->owner)->delete(route('locations.destroy', $withLog))->assertSessionHasErrors('location');

        $this->assertDatabaseHas('locations', ['id' => $withEmployee]);
        $this->assertDatabaseHas('locations', ['id' => $withLog]);
    }

    public function test_index_lists_own_company_with_counts_filters_and_unassigned_warning(): void
    {
        $e1 = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->insertEmployee($this->company, $this->owner, 'K002', true); // belum ditempatkan
        $this->insertEmployee($this->company, $this->owner, 'K003', false); // nonaktif tidak dihitung
        $cabang = $this->insertLocation($this->company, 'Cabang B');
        $this->insertLocation($this->company, 'Kantor A');
        $this->insertLocation($this->company, 'WFH', 'fleksibel', false);
        $this->placeEmployee($this->company, $cabang, $e1, $this->owner->id);

        $other = $this->createCompany('PT B');
        $this->insertLocation($other, 'Milik B');

        $this->actingAs($this->owner)->get(route('locations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('locations/index')
                ->has('locations.data', 3)
                ->where('locations.data.0.name', 'Cabang B')
                ->where('locations.data.0.employees_count', 1)
                ->where('locations.data.0.can_delete', false)
                ->where('locations.data.1.name', 'Kantor A')
                ->where('locations.data.1.gps_mode_label', 'Atur Lokasi')
                ->where('locations.data.1.latitude', -7.257472)
                ->where('locations.data.1.can_delete', true)
                ->where('locations.data.2.name', 'WFH')
                ->where('locations.data.2.gps_mode', 'fleksibel')
                ->where('locations.data.2.latitude', null)
                ->where('locations.data.2.radius_m', null)
                ->where('locations.data.2.is_active', false)
                ->missing('locations.data.0.company_id')
                ->where('defaults.radius_m', 50)
                ->where('defaults.min_radius_m', 10)
                ->where('defaults.max_radius_m', 1000)
                ->where('unassignedCount', 1));

        $count = fn (array $query) => count($this->actingAs($this->owner)->get(route('locations.index', $query))->viewData('page')['props']['locations']['data']);

        $this->assertSame(1, $count(['status' => 'nonaktif']));
        $this->assertSame(2, $count(['status' => 'aktif']));
        $this->assertSame(1, $count(['search' => 'cabang']));
        $this->assertSame(2, $count(['search' => 'depan toko'])); // patokan ikut dicari
    }
}
