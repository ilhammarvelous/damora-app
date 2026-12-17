<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LocationEmployeeTest extends TestCase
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

    private function employee(string $code, bool $active = true, string $category = 'staf_kantor'): int
    {
        return $this->insertEmployee($this->company, $this->owner, $code, $active, $category);
    }

    private function add(int $locationId, array $ids)
    {
        return $this->actingAs($this->owner)->post(route('locations.employees.store', $locationId), ['employee_ids' => $ids]);
    }

    /** @return list<int> */
    private function members(int $locationId): array
    {
        return DB::table('location_employees')->where('location_id', $locationId)->orderBy('employee_id')->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_owner_can_place_employees_with_audit(): void
    {
        $loc = $this->insertLocation($this->company, 'Kantor Pusat');
        $a = $this->employee('K001');
        $b = $this->employee('K002', true, 'sales_lapangan');

        $this->add($loc, [$a, $b])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 karyawan ditempatkan di Kantor Pusat.');

        $this->assertSame([$a, $b], $this->members($loc));
        $this->assertDatabaseHas('location_employees', ['location_id' => $loc, 'employee_id' => $a, 'company_id' => $this->company->id, 'created_by' => $this->owner->id]);

        $log = DB::table('audit_logs')->where('entity_type', 'Location')->where('entity_id', $loc)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('added_employee_ids', $log->new_value);
    }

    public function test_already_placed_employees_are_skipped(): void
    {
        $loc = $this->insertLocation($this->company);
        $a = $this->employee('K001');
        $b = $this->employee('K002');

        $this->add($loc, [$a])->assertSessionHasNoErrors();
        $this->add($loc, [$a, $b])->assertSessionHas('success', fn (string $m) => str_contains($m, '1 karyawan'));

        $auditCount = DB::table('audit_logs')->where('entity_id', $loc)->where('entity_type', 'Location')->count();
        $this->add($loc, [$a, $b])->assertSessionHas('success', fn (string $m) => str_contains($m, 'sudah ditempatkan'));

        $this->assertSame([$a, $b], $this->members($loc));
        $this->assertSame($auditCount, DB::table('audit_logs')->where('entity_id', $loc)->where('entity_type', 'Location')->count());
    }

    public function test_one_employee_can_be_placed_in_many_offices_including_flexible_and_inactive_ones(): void
    {
        $a = $this->employee('K001');
        $one = $this->insertLocation($this->company, 'Satu');
        $flexible = $this->insertLocation($this->company, 'WFH', 'fleksibel');
        $inactive = $this->insertLocation($this->company, 'Nonaktif', 'atur_lokasi', false);

        foreach ([$one, $flexible, $inactive] as $loc) {
            $this->add($loc, [$a])->assertSessionHasNoErrors();
            $this->assertSame([$a], $this->members($loc));
        }
    }

    public function test_invalid_employees_are_rejected(): void
    {
        $loc = $this->insertLocation($this->company);
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $inactive = $this->employee('K009', false);
        $mine = $this->employee('K001');

        $this->add($loc, [])->assertSessionHasErrors('employee_ids');
        $this->add($loc, [$mine, $mine])->assertSessionHasErrors('employee_ids.1');
        $this->add($loc, ['abc'])->assertSessionHasErrors('employee_ids.0');
        $this->add($loc, [$inactive])->assertSessionHasErrors('employee_ids');
        $this->add($loc, [$foreign])->assertSessionHasErrors('employee_ids');
        $this->add($loc, [999999])->assertSessionHasErrors('employee_ids');
        $this->add($loc, [$mine, $foreign])->assertSessionHasErrors('employee_ids'); // satu yang salah menggagalkan semuanya

        $this->assertSame([], $this->members($loc));
    }

    public function test_owner_can_remove_an_employee_with_audit(): void
    {
        $loc = $this->insertLocation($this->company, 'Kantor Pusat');
        $a = $this->employee('K001');
        $b = $this->employee('K002', false); // karyawan nonaktif tetap bisa dikeluarkan
        $this->placeEmployee($this->company, $loc, $a, $this->owner->id);
        $this->placeEmployee($this->company, $loc, $b, $this->owner->id);

        $this->actingAs($this->owner)->delete(route('locations.employees.destroy', [$loc, $b]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([$a], $this->members($loc));
        $log = DB::table('audit_logs')->where('entity_type', 'Location')->where('entity_id', $loc)->where('reason', 'Karyawan dikeluarkan dari kantor.')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('removed_employee_ids', $log->old_value);

        // Bukan anggota: ditolak
        $this->actingAs($this->owner)->delete(route('locations.employees.destroy', [$loc, $b]))->assertSessionHasErrors('employee');
        $this->assertDatabaseHas('employees', ['id' => $b]);
    }

    public function test_removing_keeps_attendance_history(): void
    {
        $loc = $this->insertLocation($this->company);
        $a = $this->employee('K001');
        $this->placeEmployee($this->company, $loc, $a, $this->owner->id);
        $logId = $this->insertAttendanceLog($this->company, $a, $loc);

        $this->actingAs($this->owner)->delete(route('locations.employees.destroy', [$loc, $a]))->assertSessionHasNoErrors();

        $this->assertSame([], $this->members($loc));
        $this->assertDatabaseHas('attendance_logs', ['id' => $logId, 'location_id' => $loc]);
    }

    public function test_members_are_listed_with_search_and_pagination(): void
    {
        $loc = $this->insertLocation($this->company);
        $other = $this->insertLocation($this->company, 'Lain');
        $ids = [];
        foreach (range(1, 12) as $i) {
            $ids[] = $code = 'K'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $this->placeEmployee($this->company, $loc, $this->employee($code), $this->owner->id);
        }
        $this->placeEmployee($this->company, $other, $this->employee('K099'), $this->owner->id);

        $url = route('locations.employees.index', $loc);

        $this->actingAs($this->owner)->getJson($url)->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.employee_code', 'K001')
            ->assertJsonMissingPath('data.0.company_id')
            ->assertJsonMissingPath('data.0.face_embedding');

        $this->actingAs($this->owner)->getJson($url.'?page=2')->assertJsonCount(2, 'data');
        $this->actingAs($this->owner)->getJson($url.'?search=K005')->assertJsonCount(1, 'data')->assertJsonPath('data.0.employee_code', 'K005');
        // $this->actingAs($this->owner)->getJson($url.'?search=karyawan k01')->assertJsonCount(0, 'data');
        $this->actingAs($this->owner)->getJson($url.'?search=tidak ada')->assertJsonCount(0, 'data');
    }

    public function test_candidates_exclude_members_inactive_and_other_company_employees(): void
    {
        $loc = $this->insertLocation($this->company);
        $member = $this->employee('K001');
        $this->employee('K002');
        $this->employee('K003', false);
        $this->placeEmployee($this->company, $loc, $member, $this->owner->id);

        $other = $this->createCompany('PT B');
        $this->insertEmployee($other, $this->createOwner($other, 'owner@b.test'), 'K004', true);

        $url = route('locations.employees.candidates', $loc);

        $codes = collect($this->actingAs($this->owner)->getJson($url)->assertOk()->json('data'))->pluck('employee_code')->all();
        $this->assertSame(['K002'], $codes);

        $this->actingAs($this->owner)->getJson($url.'?q=zzz')->assertJsonCount(0, 'data');
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $loc = $this->insertLocation($this->company);
        $a = $this->employee('K001');
        $this->placeEmployee($this->company, $loc, $a, $this->owner->id);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->getJson(route('locations.employees.index', $loc))->assertForbidden();
        $this->actingAs($user)->getJson(route('locations.employees.candidates', $loc))->assertForbidden();
        $this->actingAs($user)->post(route('locations.employees.store', $loc), ['employee_ids' => [$a]])->assertForbidden();
        $this->actingAs($user)->delete(route('locations.employees.destroy', [$loc, $a]))->assertForbidden();
        $this->assertSame([$a], $this->members($loc));

        auth()->logout();
        $this->getJson(route('locations.employees.index', $loc))->assertUnauthorized();
    }

    public function test_owner_cannot_touch_other_company_location_or_employee(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignLoc = $this->insertLocation($other, 'Milik B');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $this->placeEmployee($other, $foreignLoc, $foreignEmployee, $otherOwner->id);
        $mine = $this->employee('K002');
        $myLoc = $this->insertLocation($this->company);
        $this->placeEmployee($this->company, $myLoc, $mine, $this->owner->id);

        $this->actingAs($this->owner)->getJson(route('locations.employees.index', $foreignLoc))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('locations.employees.candidates', $foreignLoc))->assertNotFound();
        $this->add($foreignLoc, [$mine])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('locations.employees.destroy', [$foreignLoc, $foreignEmployee]))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('locations.employees.destroy', [$myLoc, $foreignEmployee]))->assertNotFound();

        $this->assertSame([$foreignEmployee], $this->members($foreignLoc));
        $this->assertSame([$mine], $this->members($myLoc));
    }
}
