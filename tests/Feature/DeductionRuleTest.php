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

class DeductionRuleTest extends TestCase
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

    private function payload(array $override = []): array
    {
        return array_merge([
            'rule_type' => 'terlambat',
            'is_active' => true,
            'interval_minutes' => 15,
            'tolerance_minutes' => 5,
            'amount_type' => 'tetap',
            'amount' => 10000,
            'effective_from' => '2026-01-01',
        ], $override);
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('deduction-rules.store'), $payload);
    }

    private function day(int $offset): string
    {
        return now('Asia/Jakarta')->addDays($offset)->toDateString();
    }

    public function test_owner_can_create_a_late_rule_with_audit(): void
    {
        $this->save($this->payload())->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Aturan potongan baru disimpan.');

        $this->assertDatabaseHas('deduction_rules', [
            'company_id' => $this->company->id, 'rule_type' => 'terlambat', 'is_active' => true,
            'interval_minutes' => 15, 'tolerance_minutes' => 5, 'amount_type' => 'tetap', 'amount' => 10000,
            'effective_from' => '2026-01-01', 'created_by' => $this->owner->id,
        ]);
        $id = DB::table('deduction_rules')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'DeductionRule', 'entity_id' => $id, 'action' => 'buat']);
    }

    public function test_interval_and_tolerance_are_ignored_for_other_types(): void
    {
        $this->save($this->payload(['rule_type' => 'alpa', 'interval_minutes' => 30, 'tolerance_minutes' => 10, 'amount_type' => 'persen_upah_harian', 'amount' => 100]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deduction_rules', ['rule_type' => 'alpa', 'interval_minutes' => null, 'tolerance_minutes' => 0]);
    }

    public function test_percent_amount_can_have_two_decimals(): void
    {
        $this->save($this->payload(['rule_type' => 'izin_berlebih', 'amount_type' => 'persen_upah_harian', 'amount' => 12.5]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deduction_rules', ['rule_type' => 'izin_berlebih', 'amount' => 12.5]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $post = fn (array $override) => $this->save($this->payload($override));

        $post(['rule_type' => 'bolos'])->assertSessionHasErrors('rule_type');
        $post(['is_active' => null])->assertSessionHasErrors('is_active');
        $post(['interval_minutes' => null])->assertSessionHasErrors('interval_minutes'); // wajib untuk terlambat
        $post(['interval_minutes' => 0])->assertSessionHasErrors('interval_minutes');
        $post(['interval_minutes' => 481])->assertSessionHasErrors('interval_minutes');
        $post(['tolerance_minutes' => -1])->assertSessionHasErrors('tolerance_minutes');
        $post(['tolerance_minutes' => 241])->assertSessionHasErrors('tolerance_minutes');
        $post(['amount_type' => 'bonus'])->assertSessionHasErrors('amount_type');
        $post(['amount' => -1])->assertSessionHasErrors('amount');
        $post(['amount' => 'abc'])->assertSessionHasErrors('amount');
        $post(['amount' => 100.5])->assertSessionHasErrors('amount');           // nominal tetap harus bulat
        $post(['amount' => 100_000_001])->assertSessionHasErrors('amount');
        $post(['amount_type' => 'persen_upah_harian', 'amount' => 101])->assertSessionHasErrors('amount');
        $post(['amount_type' => 'persen_upah_harian', 'amount' => 12.345])->assertSessionHasErrors('amount');
        $post(['amount' => 0])->assertSessionHasErrors('amount');               // aktif harus bernominal
        $post(['effective_from' => '01/01/2026'])->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('deduction_rules', 0);
    }

    public function test_inactive_rule_may_have_zero_amount(): void
    {
        $this->save($this->payload(['is_active' => false, 'amount' => 0]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deduction_rules', ['rule_type' => 'terlambat', 'is_active' => false, 'amount' => 0]);
    }

    public function test_effective_date_is_unique_per_type_and_company(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertDeductionRule($this->company, $this->owner->id, 'terlambat', '2026-01-01', true, 'tetap', 10000, 15);

        $this->save($this->payload())->assertSessionHasErrors('effective_from');
        $this->save($this->payload(['rule_type' => 'alpa']))->assertSessionHasNoErrors();
        $this->actingAs($otherOwner)->post(route('deduction-rules.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('deduction_rules', 3);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->save($this->payload(['company_id' => $other->id, 'created_by' => 999]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deduction_rules', ['company_id' => $this->company->id, 'created_by' => $this->owner->id]);
        $this->assertDatabaseMissing('deduction_rules', ['company_id' => $other->id]);
    }

    public function test_final_payroll_period_blocks_new_versions_inside_it(): void
    {
        $this->insertPayrollPeriod($this->company, '2026-01-01', '2026-01-31', 'final', $this->owner->id);

        $this->save($this->payload(['effective_from' => '2026-01-15']))->assertSessionHasErrors('effective_from');
        $this->save($this->payload(['effective_from' => '2026-02-01']))->assertSessionHasNoErrors();
    }

    public function test_only_future_versions_can_be_deleted(): void
    {
        $current = $this->insertDeductionRule($this->company, $this->owner->id, 'alpa', '2020-01-01');
        $future = $this->insertDeductionRule($this->company, $this->owner->id, 'alpa', $this->day(30));

        $this->actingAs($this->owner)->delete(route('deduction-rules.destroy', $current))->assertSessionHasErrors('rule');
        $this->assertDatabaseHas('deduction_rules', ['id' => $current]);

        $this->actingAs($this->owner)->delete(route('deduction-rules.destroy', $future))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('deduction_rules', ['id' => $future]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'DeductionRule', 'entity_id' => $future, 'action' => 'hapus']);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $rule = $this->insertDeductionRule($this->company, $this->owner->id, 'alpa', '2026-01-01');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('deduction-rules.index'))->assertForbidden();
        $this->actingAs($user)->post(route('deduction-rules.store'), $this->payload(['effective_from' => '2026-05-01']))->assertForbidden();
        $this->actingAs($user)->delete(route('deduction-rules.destroy', $rule))->assertForbidden();
        $this->assertDatabaseCount('deduction_rules', 1);

        auth()->logout();
        $this->get(route('deduction-rules.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_rule(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $rule = $this->insertDeductionRule($other, $otherOwner->id, 'alpa', $this->day(30));

        $this->actingAs($this->owner)->delete(route('deduction-rules.destroy', $rule))->assertNotFound();

        $this->assertDatabaseHas('deduction_rules', ['id' => $rule]);
    }

    public function test_index_shows_phases_per_type_and_isolates_company(): void
    {
        $this->insertDeductionRule($this->company, $this->owner->id, 'terlambat', '2020-01-01', true, 'tetap', 10000, 15, 5);
        $this->insertDeductionRule($this->company, $this->owner->id, 'terlambat', $this->day(30), false, 'tetap', 0, 15, 5);
        $this->insertDeductionRule($this->company, $this->owner->id, 'alpa', '2020-01-01', true, 'persen_upah_harian', 12.5);
        $other = $this->createCompany('PT B');
        $this->insertDeductionRule($other, $this->createOwner($other, 'owner@b.test')->id, 'alpa', '2020-01-01');

        // Urutan: jenis menurut abjad (alpa, terlambat), lalu tanggal terbaru lebih dulu
        $this->actingAs($this->owner)->get(route('deduction-rules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('deduction-rules/index', false)
                ->has('rules', 3)
                ->where('rules.0.rule_type', 'alpa')
                ->where('rules.0.phase', 'berlaku') // satu-satunya versi alpa, tidak terpengaruh jenis lain
                ->where('rules.0.amount', 12.5)
                ->where('rules.0.amount_type_label', 'Persen dari upah harian')
                ->where('rules.1.rule_type', 'terlambat')
                ->where('rules.1.phase', 'akan_datang')
                ->where('rules.1.can_delete', true)
                ->where('rules.1.is_active', false)
                ->where('rules.2.phase', 'berlaku')
                ->where('rules.2.amount', 10000)
                ->where('rules.2.interval_minutes', 15)
                ->where('rules.2.can_delete', false)
                ->has('types', 3)
                ->has('amountTypes', 2)
                ->missing('rules.0.company_id'));
    }
}
