<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Holiday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    use CreatesTenants;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge(['holiday_date' => '2026-08-17', 'name' => 'Hari Kemerdekaan'], $override);
    }

    private function holiday(Company $company, string $date, string $name = 'Libur'): Holiday
    {
        $holiday = new Holiday();
        $holiday->forceFill(['company_id' => $company->id, 'holiday_date' => $date, 'name' => $name])->save();

        return $holiday;
    }

    public function test_owner_can_create_holiday_with_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);

        $this->actingAs($owner)->post(route('holidays.store'), $this->payload())
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('holidays', ['company_id' => $company->id, 'holiday_date' => '2026-08-17', 'name' => 'Hari Kemerdekaan']);
        $id = DB::table('holidays')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Holiday', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $owner->id]);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $owner = $this->createOwner($companyA);

        $this->actingAs($owner)->post(route('holidays.store'), $this->payload(['company_id' => $companyB->id]))->assertRedirect();

        $this->assertDatabaseHas('holidays', ['company_id' => $companyA->id]);
        $this->assertDatabaseMissing('holidays', ['company_id' => $companyB->id]);
    }

    public function test_date_is_unique_per_company_only(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');

        $this->actingAs($ownerA)->post(route('holidays.store'), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($ownerA)->post(route('holidays.store'), $this->payload(['name' => 'Nama Lain']))->assertSessionHasErrors('holiday_date');
        $this->actingAs($ownerB)->post(route('holidays.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('holidays', 2);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $owner = $this->createOwner($this->createCompany('PT A'));
        $post = fn (array $override) => $this->actingAs($owner)->post(route('holidays.store'), $this->payload($override));

        $post(['name' => ''])->assertSessionHasErrors('name');
        $post(['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $post(['holiday_date' => ''])->assertSessionHasErrors('holiday_date');
        $post(['holiday_date' => '17-08-2026'])->assertSessionHasErrors('holiday_date');
        $post(['holiday_date' => '1999-12-31'])->assertSessionHasErrors('holiday_date');
        $post(['holiday_date' => '2100-01-01'])->assertSessionHasErrors('holiday_date');

        $this->assertDatabaseCount('holidays', 0);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $company = $this->createCompany('PT A');
        $employee = $this->createUser($company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $holiday = $this->holiday($company, '2026-08-17');

        $this->actingAs($employee)->get(route('holidays.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('holidays.store'), $this->payload(['holiday_date' => '2026-12-25']))->assertForbidden();
        $this->actingAs($employee)->put(route('holidays.update', $holiday), $this->payload(['name' => 'X']))->assertForbidden();
        $this->actingAs($employee)->delete(route('holidays.destroy', $holiday))->assertForbidden();
        $this->assertDatabaseCount('holidays', 1);

        auth()->logout();
        $this->get(route('holidays.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_holiday(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $holidayA = $this->holiday($companyA, '2026-08-17', 'Milik A');

        $this->actingAs($ownerB)->put(route('holidays.update', $holidayA), $this->payload(['name' => 'Dibajak']))->assertNotFound();
        $this->actingAs($ownerB)->delete(route('holidays.destroy', $holidayA))->assertNotFound();

        $this->assertDatabaseHas('holidays', ['id' => $holidayA->id, 'name' => 'Milik A']);
    }

    public function test_owner_can_update_holiday_and_changes_are_audited(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $holiday = $this->holiday($company, '2026-08-17', 'Lama');
        $this->holiday($company, '2026-12-25', 'Natal');

        $this->actingAs($owner)->put(route('holidays.update', $holiday), $this->payload(['name' => 'Baru', 'holiday_date' => '2026-08-18']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('holidays', ['id' => $holiday->id, 'name' => 'Baru', 'holiday_date' => '2026-08-18']);
        $log = DB::table('audit_logs')->where('entity_id', $holiday->id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('2026-08-18', $log->new_value);

        // Tanggal milik hari libur lain ditolak
        $this->actingAs($owner)->put(route('holidays.update', $holiday), $this->payload(['holiday_date' => '2026-12-25']))
            ->assertSessionHasErrors('holiday_date');

        // Tanggal sendiri boleh dipakai ulang
        $this->actingAs($owner)->put(route('holidays.update', $holiday), $this->payload(['name' => 'Baru Lagi', 'holiday_date' => '2026-08-18']))
            ->assertSessionHasNoErrors();
    }

    public function test_unchanged_update_does_not_write_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $holiday = $this->holiday($company, '2026-08-17', 'Hari Kemerdekaan');

        $this->actingAs($owner)->put(route('holidays.update', $holiday), $this->payload())->assertRedirect();

        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $holiday->id, 'action' => 'ubah']);
    }

    public function test_owner_can_delete_holiday_and_it_is_audited(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $holiday = $this->holiday($company, '2026-08-17', 'Hari Kemerdekaan');

        $this->actingAs($owner)->delete(route('holidays.destroy', $holiday))->assertRedirect();

        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
        $log = DB::table('audit_logs')->where('entity_type', 'Holiday')->where('entity_id', $holiday->id)->where('action', 'hapus')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Hari Kemerdekaan', $log->old_value);
    }

    public function test_index_filters_by_year_and_search_and_isolates_company(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $this->holiday($companyA, '2026-08-17', 'Hari Kemerdekaan');
        $this->holiday($companyA, '2026-01-01', 'Tahun Baru');
        $this->holiday($companyA, '2025-12-25', 'Natal Tahun Lalu');
        $this->holiday($companyB, '2026-05-01', 'Libur Milik B');

        $this->actingAs($ownerA)->get(route('holidays.index', ['year' => 2026]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('holidays/index', false)
                ->has('holidays', 2)
                ->where('holidays.0.name', 'Tahun Baru')
                ->where('holidays.1.name', 'Hari Kemerdekaan')
                ->where('holidays.1.holiday_date', '2026-08-17')
                ->where('holidays.1.weekday', 1) // Senin
                ->where('filters.year', 2026)
                ->where('years', fn ($years) => collect($years)->contains(2025) && collect($years)->contains(2026)));

        $this->actingAs($ownerA)->get(route('holidays.index', ['year' => 2026, 'search' => 'merdeka']))
            ->assertInertia(fn (Assert $page) => $page->component('holidays/index', false)->has('holidays', 1));

        $this->actingAs($ownerA)->get(route('holidays.index', ['year' => 2025]))
            ->assertInertia(fn (Assert $page) => $page->component('holidays/index', false)->has('holidays', 1)->where('holidays.0.name', 'Natal Tahun Lalu'));
    }
}
