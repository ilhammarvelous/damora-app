<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPayroll;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PayRateTest extends TestCase
{
    use CreatesPayroll;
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

    private function employeeId(string $code = 'K001', bool $active = true): int
    {
        return $this->insertEmployee($this->company, $this->owner, $code, $active);
    }

    /** @param list<int> $ids */
    private function payload(array $ids, array $override = []): array
    {
        return array_merge([
            'employee_ids' => $ids,
            'pay_method' => 'bulanan',
            'base_rate' => 5000000,
            'overtime_rate_per_hour' => 25000,
            'effective_from' => '2026-01-01',
        ], $override);
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('pay-rates.store'), $payload);
    }

    /** @return list<array{0: string, 1: ?string, 2: int}> */
    private function rateRows(int $employeeId): array
    {
        return DB::table('employee_pay_rates')->where('employee_id', $employeeId)->orderBy('effective_from')->get()
            ->map(fn ($row) => [
                substr((string) $row->effective_from, 0, 10),
                $row->effective_until === null ? null : substr((string) $row->effective_until, 0, 10),
                (int) $row->base_rate,
            ])->all();
    }

    public function test_owner_can_set_rate_for_one_employee_with_audit(): void
    {
        $e = $this->employeeId();

        $this->save($this->payload([$e]))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, '1 karyawan'));

        $this->assertDatabaseHas('employee_pay_rates', [
            'company_id' => $this->company->id, 'employee_id' => $e, 'pay_method' => 'bulanan',
            'base_rate' => 5000000, 'overtime_rate_per_hour' => 25000,
            'effective_from' => '2026-01-01', 'effective_until' => null, 'created_by' => $this->owner->id,
        ]);

        $id = DB::table('employee_pay_rates')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeePayRate', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_bulk_apply_sets_the_same_rate_for_many_employees(): void
    {
        $ids = [$this->employeeId('K001'), $this->employeeId('K002'), $this->employeeId('K003')];

        $this->save($this->payload($ids, ['pay_method' => 'harian', 'base_rate' => 200000]))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, '3 karyawan'));

        $this->assertSame(3, DB::table('employee_pay_rates')->where('pay_method', 'harian')->where('base_rate', 200000)->count());
        $this->assertSame(3, DB::table('audit_logs')->where('entity_type', 'EmployeePayRate')->where('action', 'buat')->count());
    }

    public function test_new_rate_closes_the_previous_open_one(): void
    {
        $e = $this->employeeId();
        $old = $this->insertPayRate($this->company, $e, $this->owner->id, '2026-01-01');

        $this->save($this->payload([$e], ['effective_from' => '2026-07-01', 'base_rate' => 6000000]))->assertSessionHasNoErrors();

        $this->assertSame([['2026-01-01', '2026-06-30', 5000000], ['2026-07-01', null, 6000000]], $this->rateRows($e));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeePayRate', 'entity_id' => $old, 'action' => 'ubah']);
    }

    public function test_identical_rate_is_skipped_as_unchanged(): void
    {
        $e1 = $this->employeeId('K001');
        $e2 = $this->employeeId('K002');
        $this->insertPayRate($this->company, $e1, $this->owner->id, '2026-01-01');

        $this->save($this->payload([$e1, $e2], ['effective_from' => '2026-07-01']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, '1 karyawan') && str_contains($m, 'tidak berubah'));

        $this->assertCount(1, $this->rateRows($e1));
        $this->assertCount(1, $this->rateRows($e2));

        $this->save($this->payload([$e1, $e2], ['effective_from' => '2026-09-01']))
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Tidak ada perubahan'));

        $this->assertCount(1, $this->rateRows($e1));
    }

    public function test_effective_date_must_be_after_the_latest_rate(): void
    {
        $e = $this->employeeId();
        $this->insertPayRate($this->company, $e, $this->owner->id, '2026-07-01');

        $this->save($this->payload([$e], ['effective_from' => '2026-03-01', 'base_rate' => 6000000]))->assertSessionHasErrors('effective_from');
        $this->save($this->payload([$e], ['effective_from' => '2026-07-01', 'base_rate' => 6000000]))->assertSessionHasErrors('effective_from');

        $this->assertSame([['2026-07-01', null, 5000000]], $this->rateRows($e));
    }

    public function test_one_stale_employee_rejects_the_whole_bulk_save(): void
    {
        $e1 = $this->employeeId('K001');
        $e2 = $this->employeeId('K002');
        $this->insertPayRate($this->company, $e2, $this->owner->id, '2026-07-01');

        $this->save($this->payload([$e1, $e2], ['effective_from' => '2026-03-01']))->assertSessionHasErrors('effective_from');

        $this->assertSame([], $this->rateRows($e1));
    }

    public function test_effective_date_cannot_be_before_employee_start_date(): void
    {
        $e = $this->employeeId(); // mulai bekerja 2020-01-01

        $this->save($this->payload([$e], ['effective_from' => '2019-12-31']))->assertSessionHasErrors('effective_from');
        $this->save($this->payload([$e], ['effective_from' => '2020-01-01']))->assertSessionHasNoErrors();
    }

    public function test_final_payroll_period_blocks_changes_inside_it(): void
    {
        $e = $this->employeeId();
        $this->insertPayrollPeriod($this->company, '2026-01-01', '2026-01-31', 'final', $this->owner->id);

        $this->save($this->payload([$e], ['effective_from' => '2026-01-15']))->assertSessionHasErrors('effective_from');
        $this->save($this->payload([$e], ['effective_from' => '2026-01-31']))->assertSessionHasErrors('effective_from');
        $this->assertSame([], $this->rateRows($e));

        $this->save($this->payload([$e], ['effective_from' => '2026-02-01']))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->rateRows($e));
    }

    public function test_draft_period_does_not_block(): void
    {
        $e = $this->employeeId();
        $this->insertPayrollPeriod($this->company, '2026-01-01', '2026-01-31', 'draf', $this->owner->id);

        $this->save($this->payload([$e], ['effective_from' => '2026-01-15']))->assertSessionHasNoErrors();
    }

    public function test_invalid_input_is_rejected(): void
    {
        $e = $this->employeeId();
        $post = fn (array $override) => $this->save($this->payload([$e], $override));

        $post(['base_rate' => -1])->assertSessionHasErrors('base_rate');
        $post(['base_rate' => '5000000.5'])->assertSessionHasErrors('base_rate');
        $post(['base_rate' => 1_000_000_001])->assertSessionHasErrors('base_rate');
        $post(['base_rate' => null])->assertSessionHasErrors('base_rate');
        $post(['base_rate' => 'abc'])->assertSessionHasErrors('base_rate');
        $post(['overtime_rate_per_hour' => -5])->assertSessionHasErrors('overtime_rate_per_hour');
        $post(['overtime_rate_per_hour' => 10_000_001])->assertSessionHasErrors('overtime_rate_per_hour');
        $post(['overtime_rate_per_hour' => null])->assertSessionHasErrors('overtime_rate_per_hour');
        $post(['pay_method' => 'tahunan'])->assertSessionHasErrors('pay_method');
        $post(['effective_from' => '01/01/2026'])->assertSessionHasErrors('effective_from');
        $post(['effective_from' => '1999-12-31'])->assertSessionHasErrors('effective_from');
        $this->save($this->payload([]))->assertSessionHasErrors('employee_ids');
        $this->save($this->payload([$e, $e]))->assertSessionHasErrors('employee_ids.1');
        $this->save($this->payload(['abc']))->assertSessionHasErrors('employee_ids.0');

        $this->assertDatabaseCount('employee_pay_rates', 0);
    }

    public function test_zero_amounts_are_allowed(): void
    {
        $e = $this->employeeId();

        $this->save($this->payload([$e], ['base_rate' => 0, 'overtime_rate_per_hour' => 0]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_pay_rates', ['employee_id' => $e, 'base_rate' => 0, 'overtime_rate_per_hour' => 0]);
    }

    public function test_employees_must_be_active_and_from_this_company(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $inactive = $this->employeeId('K009', false);
        $mine = $this->employeeId('K001');

        $this->save($this->payload([$foreign]))->assertSessionHasErrors('employee_ids');
        $this->save($this->payload([$inactive]))->assertSessionHasErrors('employee_ids');
        $this->save($this->payload([999999]))->assertSessionHasErrors('employee_ids');
        $this->save($this->payload([$mine, $foreign]))->assertSessionHasErrors('employee_ids');

        $this->assertDatabaseCount('employee_pay_rates', 0);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');
        $e = $this->employeeId();

        $this->save($this->payload([$e], ['company_id' => $other->id, 'created_by' => 999]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_pay_rates', ['company_id' => $this->company->id, 'created_by' => $this->owner->id]);
        $this->assertDatabaseMissing('employee_pay_rates', ['company_id' => $other->id]);
    }

    public function test_deleting_the_latest_rate_reopens_the_previous_one(): void
    {
        $e = $this->employeeId();
        $a = $this->insertPayRate($this->company, $e, $this->owner->id, '2026-01-01', '2026-06-30');
        $b = $this->insertPayRate($this->company, $e, $this->owner->id, '2026-07-01', null, 6000000);

        $this->actingAs($this->owner)->delete(route('pay-rates.destroy', $a))->assertSessionHasErrors('pay_rate');
        $this->assertCount(2, $this->rateRows($e));

        $this->actingAs($this->owner)->delete(route('pay-rates.destroy', $b))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([['2026-01-01', null, 5000000]], $this->rateRows($e));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeePayRate', 'entity_id' => $b, 'action' => 'hapus']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeePayRate', 'entity_id' => $a, 'action' => 'ubah']);

        $this->actingAs($this->owner)->delete(route('pay-rates.destroy', $a))->assertSessionHasNoErrors();
        $this->assertSame([], $this->rateRows($e));
    }

    public function test_final_period_blocks_deleting_rates_inside_it(): void
    {
        $e1 = $this->employeeId('K001');
        $e2 = $this->employeeId('K002');
        $inside = $this->insertPayRate($this->company, $e1, $this->owner->id, '2026-01-01');
        $after = $this->insertPayRate($this->company, $e2, $this->owner->id, '2026-02-01');
        $this->insertPayrollPeriod($this->company, '2026-01-01', '2026-01-31', 'final', $this->owner->id);

        $this->actingAs($this->owner)->delete(route('pay-rates.destroy', $inside))->assertSessionHasErrors('pay_rate');
        $this->assertDatabaseHas('employee_pay_rates', ['id' => $inside]);

        $this->actingAs($this->owner)->delete(route('pay-rates.destroy', $after))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('employee_pay_rates', ['id' => $after]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $e = $this->employeeId();
        $rate = $this->insertPayRate($this->company, $e, $this->owner->id, '2026-01-01');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('pay-rates.index'))->assertForbidden();
        $this->actingAs($user)->post(route('pay-rates.store'), $this->payload([$e], ['effective_from' => '2026-07-01']))->assertForbidden();
        $this->actingAs($user)->delete(route('pay-rates.destroy', $rate))->assertForbidden();
        $this->assertDatabaseCount('employee_pay_rates', 1);

        auth()->logout();
        $this->get(route('pay-rates.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_rate(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $rate = $this->insertPayRate($other, $foreign, $otherOwner->id, '2026-01-01');

        $this->actingAs($this->owner)->delete(route('pay-rates.destroy', $rate))->assertNotFound();

        $this->assertDatabaseHas('employee_pay_rates', ['id' => $rate]);
    }

    public function test_index_shows_current_upcoming_history_filters_and_isolation(): void
    {
        $today = now('Asia/Jakarta');
        $upcoming = $today->copy()->addDays(10)->toDateString();
        $e1 = $this->employeeId('K001');
        $this->employeeId('K002');
        $e3 = $this->employeeId('K003');
        $this->employeeId('K004', false);
        $this->insertPayRate($this->company, $e1, $this->owner->id, '2020-01-01');
        $this->insertPayRate($this->company, $e3, $this->owner->id, $upcoming);

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $this->insertPayRate($other, $foreign, $otherOwner->id, '2020-01-01');

        $this->actingAs($this->owner)->get(route('pay-rates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('pay-rates/index', false)
                ->has('employees.data', 4)
                ->where('employees.data.0.employee_code', 'K001')
                ->where('employees.data.0.current.base_rate', 5000000)
                ->where('employees.data.0.current.pay_method_label', 'Bulanan')
                ->where('employees.data.0.current.can_delete', true)
                ->has('employees.data.0.history', 1)
                ->where('employees.data.1.current', null)
                ->where('employees.data.2.current', null)
                ->where('employees.data.2.upcoming.effective_from', $upcoming)
                ->where('employees.data.3.is_active', false)
                ->where('missingCount', 2) // K002 dan K003 aktif tanpa tarif yang berlaku hari ini
                ->has('methods', 4)
                ->has('categories', 2)
                ->where('defaults.today', $today->toDateString())
                ->missing('employees.data.0.company_id')
                ->missing('employees.data.0.current.created_by'));

        $count = fn (array $query) => count($this->actingAs($this->owner)->get(route('pay-rates.index', $query))->viewData('page')['props']['employees']['data']);

        $this->assertSame(3, $count(['rate' => 'belum']));
        $this->assertSame(2, $count(['rate' => 'belum', 'status' => 'aktif']));
        $this->assertSame(3, $count(['status' => 'aktif']));
        $this->assertSame(1, $count(['search' => 'K002']));
    }
}
