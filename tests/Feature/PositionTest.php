<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesEmployeeReferences;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PositionTest extends TestCase
{
    use CreatesEmployeeReferences;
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

    private function store(array $body)
    {
        return $this->actingAs($this->owner)->post(route('positions.store'), $body);
    }

    private function employee(string $code, bool $active = true): int
    {
        return $this->insertEmployee($this->company, $this->owner, $code, $active);
    }

    private function place(int $positionId, int $employeeId): void
    {
        $this->setEmployeeReference($employeeId, 'position_id', $positionId);
    }

    /** @return list<int> */
    private function members(int $positionId): array
    {
        return DB::table('employees')->where('position_id', $positionId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function add(int $positionId, array $ids)
    {
        return $this->actingAs($this->owner)->post(route('positions.employees.store', $positionId), ['employee_ids' => $ids]);
    }

    public function test_owner_can_create_with_audit_and_optional_description(): void
    {
        $this->store(['name' => '  Operator  ', 'description' => ''])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Jabatan berhasil ditambahkan.');
        $this->store(['name' => 'Mandor', 'description' => 'Mengawasi operator'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('positions', ['company_id' => $this->company->id, 'name' => 'Operator', 'description' => null]);
        $this->assertDatabaseHas('positions', ['name' => 'Mandor', 'description' => 'Mengawasi operator']);
        $id = DB::table('positions')->where('name', 'Operator')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Position', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_invalid_and_duplicate_input_is_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertPosition($this->company, 'Operator');

        $this->store(['name' => ''])->assertSessionHasErrors('name');
        $this->store(['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $this->store(['name' => 'operator'])->assertSessionHasErrors('name');
        $this->store(['name' => 'Admin', 'description' => str_repeat('a', 1001)])->assertSessionHasErrors('description');
        $this->assertDatabaseCount('positions', 1);

        $this->actingAs($otherOwner)->post(route('positions.store'), ['name' => 'Operator'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('positions', 2);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store(['name' => 'Uji', 'company_id' => $other->id])->assertRedirect();

        $this->assertDatabaseHas('positions', ['company_id' => $this->company->id, 'name' => 'Uji']);
        $this->assertDatabaseMissing('positions', ['company_id' => $other->id]);
    }

    public function test_owner_can_update_and_unchanged_update_is_not_audited(): void
    {
        $id = $this->insertPosition($this->company, 'Nama Lama', 'Uraian');
        $this->insertPosition($this->company, 'Nama Lain');
        $url = route('positions.update', $id);

        $this->actingAs($this->owner)->put($url, ['name' => 'Nama Lama', 'description' => 'Uraian'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Position', 'entity_id' => $id, 'action' => 'ubah']);

        $this->actingAs($this->owner)->put($url, ['name' => 'nama lain'])->assertSessionHasErrors('name');

        $this->actingAs($this->owner)->put($url, ['name' => 'Nama Baru', 'description' => null])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('positions', ['id' => $id, 'name' => 'Nama Baru', 'description' => null]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Position', 'entity_id' => $id, 'action' => 'ubah']);
    }

    public function test_position_with_employees_cannot_be_deleted_until_emptied(): void
    {
        $position = $this->insertPosition($this->company);
        $a = $this->employee('K001');
        $this->place($position, $a);

        $this->actingAs($this->owner)->delete(route('positions.destroy', $position))->assertSessionHasErrors('position');
        $this->assertDatabaseHas('positions', ['id' => $position]);

        $this->actingAs($this->owner)->delete(route('positions.employees.destroy', [$position, $a]))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->delete(route('positions.destroy', $position))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('positions', ['id' => $position]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Position', 'entity_id' => $position, 'action' => 'hapus']);
    }

    public function test_owner_can_place_employees_with_audit(): void
    {
        $position = $this->insertPosition($this->company, 'Operator');
        $a = $this->employee('K001');
        $b = $this->employee('K002');

        $this->add($position, [$a, $b])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 karyawan ditempatkan pada jabatan Operator.');

        $this->assertSame([$a, $b], $this->members($position));
        $log = DB::table('audit_logs')->where('entity_type', 'Position')->where('entity_id', $position)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('added_employee_ids', $log->new_value);
    }

    public function test_employees_already_in_this_position_are_skipped(): void
    {
        $position = $this->insertPosition($this->company);
        $a = $this->employee('K001');
        $b = $this->employee('K002');

        $this->add($position, [$a])->assertSessionHasNoErrors();
        $this->add($position, [$a, $b])->assertSessionHas('success', fn (string $m) => str_contains($m, '1 karyawan'));

        $audits = DB::table('audit_logs')->where('entity_type', 'Position')->where('entity_id', $position)->count();
        $this->add($position, [$a, $b])->assertSessionHas('success', fn (string $m) => str_contains($m, 'sudah memegang jabatan ini'));

        $this->assertSame([$a, $b], $this->members($position));
        $this->assertSame($audits, DB::table('audit_logs')->where('entity_type', 'Position')->where('entity_id', $position)->count());
    }

    public function test_employee_with_another_position_is_rejected_and_nothing_changes(): void
    {
        $first = $this->insertPosition($this->company, 'Operator');
        $second = $this->insertPosition($this->company, 'Mandor');
        $a = $this->employee('K001');
        $b = $this->employee('K002');
        $this->place($first, $a);

        $this->add($second, [$a, $b])->assertSessionHasErrors('employee_ids');

        $this->assertSame([$a], $this->members($first));
        $this->assertSame([], $this->members($second));
    }

    public function test_invalid_employees_are_rejected(): void
    {
        $position = $this->insertPosition($this->company);
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $inactive = $this->employee('K009', false);
        $mine = $this->employee('K001');

        $this->add($position, [])->assertSessionHasErrors('employee_ids');
        $this->add($position, [$mine, $mine])->assertSessionHasErrors('employee_ids.1');
        $this->add($position, ['abc'])->assertSessionHasErrors('employee_ids.0');
        $this->add($position, [$inactive])->assertSessionHasErrors('employee_ids');
        $this->add($position, [$foreign])->assertSessionHasErrors('employee_ids');
        $this->add($position, [999999])->assertSessionHasErrors('employee_ids');
        $this->add($position, [$mine, $foreign])->assertSessionHasErrors('employee_ids');

        $this->assertSame([], $this->members($position));
    }

    public function test_owner_can_remove_an_employee_with_audit(): void
    {
        $position = $this->insertPosition($this->company);
        $a = $this->employee('K001');
        $b = $this->employee('K002', false); // karyawan nonaktif tetap bisa dikeluarkan
        $this->place($position, $a);
        $this->place($position, $b);

        $this->actingAs($this->owner)->delete(route('positions.employees.destroy', [$position, $b]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([$a], $this->members($position));
        $log = DB::table('audit_logs')->where('entity_type', 'Position')->where('reason', 'Karyawan dikeluarkan dari jabatan.')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('removed_employee_ids', $log->old_value);

        $this->actingAs($this->owner)->delete(route('positions.employees.destroy', [$position, $b]))->assertSessionHasErrors('employee');
    }

    public function test_members_are_listed_with_search_and_pagination(): void
    {
        $position = $this->insertPosition($this->company);
        $other = $this->insertPosition($this->company, 'Lain');
        foreach (range(1, 12) as $i) {
            $this->place($position, $this->employee('K'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)));
        }
        $this->place($other, $this->employee('K099'));

        $url = route('positions.employees.index', $position);

        $this->actingAs($this->owner)->getJson($url)->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('data.0.employee_code', 'K001')
            ->assertJsonMissingPath('data.0.company_id')
            ->assertJsonMissingPath('data.0.face_embedding');

        $this->actingAs($this->owner)->getJson($url.'?page=2')->assertJsonCount(2, 'data');
        $this->actingAs($this->owner)->getJson($url.'?search=K005')->assertJsonCount(1, 'data');
    }

    public function test_candidates_are_active_employees_without_any_position(): void
    {
        $position = $this->insertPosition($this->company);
        $other = $this->insertPosition($this->company, 'Lain');
        $this->place($position, $this->employee('K001'));
        $this->place($other, $this->employee('K002'));
        $this->employee('K003');
        $this->employee('K004', false);

        $codes = collect($this->actingAs($this->owner)->getJson(route('positions.employees.candidates', $position))->assertOk()->json('data'))->pluck('employee_code')->all();

        $this->assertSame(['K003'], $codes);
    }

    public function test_employee_role_guest_and_other_company_cannot_use_the_endpoints(): void
    {
        $position = $this->insertPosition($this->company);
        $a = $this->employee('K001');
        $this->place($position, $a);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('positions.index'))->assertForbidden();
        $this->actingAs($user)->post(route('positions.store'), ['name' => 'Baru'])->assertForbidden();
        $this->actingAs($user)->getJson(route('positions.employees.index', $position))->assertForbidden();
        $this->actingAs($user)->getJson(route('positions.employees.candidates', $position))->assertForbidden();
        $this->actingAs($user)->post(route('positions.employees.store', $position), ['employee_ids' => [$a]])->assertForbidden();
        $this->actingAs($user)->delete(route('positions.employees.destroy', [$position, $a]))->assertForbidden();

        auth()->logout();
        $this->getJson(route('positions.employees.index', $position))->assertUnauthorized();

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertPosition($other, 'Milik B');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', true);

        $this->actingAs($otherOwner)->getJson(route('positions.employees.index', $position))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('positions.employees.index', $foreign))->assertNotFound();
        $this->actingAs($this->owner)->put(route('positions.update', $foreign), ['name' => 'Dibajak'])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('positions.destroy', $foreign))->assertNotFound();
        $this->add($foreign, [$a])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('positions.employees.destroy', [$position, $foreignEmployee]))->assertNotFound();

        $this->assertSame([$a], $this->members($position));
    }

    public function test_index_shows_counts_delete_state_and_searches_description(): void
    {
        $busy = $this->insertPosition($this->company, 'Operator');
        $this->insertPosition($this->company, 'Mandor', 'Mengawasi lapangan');
        $this->insertPosition($this->createCompany('PT B'), 'Milik B');
        $this->place($busy, $this->employee('K001'));

        $this->actingAs($this->owner)->get(route('positions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('positions/index')
                ->has('positions.data', 2)
                ->where('positions.data.0.name', 'Mandor')
                ->where('positions.data.0.employees_count', 0)
                ->where('positions.data.0.can_delete', true)
                ->where('positions.data.1.name', 'Operator')
                ->where('positions.data.1.employees_count', 1)
                ->where('positions.data.1.can_delete', false)
                ->whereType('positions.data.1.delete_blocked_reason', 'string')
                ->missing('positions.data.0.company_id'));

        $found = $this->actingAs($this->owner)->get(route('positions.index', ['search' => 'lapangan']))->viewData('page')['props']['positions']['data'];
        $this->assertCount(1, $found);
        $this->assertSame('Mandor', $found[0]['name']);
    }
}
