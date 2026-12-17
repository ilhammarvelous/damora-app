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

class OvertimeRuleTest extends TestCase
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
            'rounding_mode' => 'terdekat',
            'rounding_interval_minutes' => 15,
            'minimum_minutes' => 30,
            'effective_from' => '2026-01-01',
        ], $override);
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('overtime-rules.store'), $payload);
    }

    private function day(int $offset): string
    {
        return now('Asia/Jakarta')->addDays($offset)->toDateString();
    }

    public function test_owner_can_create_a_version_with_audit(): void
    {
        $this->save($this->payload())->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Aturan lembur baru disimpan.');

        $this->assertDatabaseHas('overtime_rules', [
            'company_id' => $this->company->id, 'rounding_mode' => 'terdekat', 'rounding_interval_minutes' => 15,
            'minimum_minutes' => 30, 'effective_from' => '2026-01-01', 'created_by' => $this->owner->id,
        ]);
        $id = DB::table('overtime_rules')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRule', 'entity_id' => $id, 'action' => 'buat']);
    }

    public function test_no_rounding_stores_a_one_minute_interval(): void
    {
        $this->save($this->payload(['rounding_mode' => 'tidak', 'rounding_interval_minutes' => null]))->assertSessionHasNoErrors();
        $this->save($this->payload(['rounding_mode' => 'tidak', 'rounding_interval_minutes' => 30, 'effective_from' => '2026-02-01']))->assertSessionHasNoErrors();

        $this->assertSame(2, DB::table('overtime_rules')->where('rounding_interval_minutes', 1)->count());
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->save($this->payload(['company_id' => $other->id, 'created_by' => 999]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('overtime_rules', ['company_id' => $this->company->id, 'created_by' => $this->owner->id]);
        $this->assertDatabaseMissing('overtime_rules', ['company_id' => $other->id]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $post = fn (array $override) => $this->save($this->payload($override));

        $post(['rounding_mode' => 'bulat'])->assertSessionHasErrors('rounding_mode');
        $post(['rounding_interval_minutes' => 0])->assertSessionHasErrors('rounding_interval_minutes');
        $post(['rounding_interval_minutes' => 61])->assertSessionHasErrors('rounding_interval_minutes');
        $post(['rounding_interval_minutes' => null])->assertSessionHasErrors('rounding_interval_minutes');
        $post(['minimum_minutes' => -1])->assertSessionHasErrors('minimum_minutes');
        $post(['minimum_minutes' => 241])->assertSessionHasErrors('minimum_minutes');
        $post(['minimum_minutes' => null])->assertSessionHasErrors('minimum_minutes');
        $post(['effective_from' => '01-01-2026'])->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('overtime_rules', 0);
    }

    public function test_effective_date_is_unique_per_company_only(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertOvertimeRule($this->company, $this->owner->id, '2026-01-01');

        $this->save($this->payload())->assertSessionHasErrors('effective_from');
        $this->actingAs($otherOwner)->post(route('overtime-rules.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('overtime_rules', 2);
    }

    public function test_final_payroll_period_blocks_new_versions_inside_it(): void
    {
        $this->insertPayrollPeriod($this->company, '2026-01-01', '2026-01-31', 'final', $this->owner->id);

        $this->save($this->payload(['effective_from' => '2026-01-31']))->assertSessionHasErrors('effective_from');
        $this->save($this->payload(['effective_from' => '2026-02-01']))->assertSessionHasNoErrors();
    }

    public function test_only_future_versions_can_be_deleted(): void
    {
        $past = $this->insertOvertimeRule($this->company, $this->owner->id, '2019-01-01');
        $current = $this->insertOvertimeRule($this->company, $this->owner->id, '2020-01-01');
        $future = $this->insertOvertimeRule($this->company, $this->owner->id, $this->day(30));

        $this->actingAs($this->owner)->delete(route('overtime-rules.destroy', $past))->assertSessionHasErrors('rule');
        $this->actingAs($this->owner)->delete(route('overtime-rules.destroy', $current))->assertSessionHasErrors('rule');
        $this->assertDatabaseCount('overtime_rules', 3);

        $this->actingAs($this->owner)->delete(route('overtime-rules.destroy', $future))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('overtime_rules', ['id' => $future]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRule', 'entity_id' => $future, 'action' => 'hapus']);
    }

    public function test_company_must_keep_an_effective_rule(): void
    {
        $future = $this->insertOvertimeRule($this->company, $this->owner->id, $this->day(30));

        $this->actingAs($this->owner)->delete(route('overtime-rules.destroy', $future))->assertSessionHasErrors('rule');

        $this->assertDatabaseHas('overtime_rules', ['id' => $future]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $rule = $this->insertOvertimeRule($this->company, $this->owner->id, '2026-01-01');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('overtime-rules.index'))->assertForbidden();
        $this->actingAs($user)->post(route('overtime-rules.store'), $this->payload(['effective_from' => '2026-05-01']))->assertForbidden();
        $this->actingAs($user)->delete(route('overtime-rules.destroy', $rule))->assertForbidden();
        $this->assertDatabaseCount('overtime_rules', 1);

        auth()->logout();
        $this->get(route('overtime-rules.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_rule(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $rule = $this->insertOvertimeRule($other, $otherOwner->id, $this->day(30));

        $this->actingAs($this->owner)->delete(route('overtime-rules.destroy', $rule))->assertNotFound();

        $this->assertDatabaseHas('overtime_rules', ['id' => $rule]);
    }

    public function test_index_shows_phases_and_isolates_company(): void
    {
        $this->insertOvertimeRule($this->company, $this->owner->id, '2019-01-01');
        $this->insertOvertimeRule($this->company, $this->owner->id, '2020-01-01');
        $this->insertOvertimeRule($this->company, $this->owner->id, $this->day(30));
        $other = $this->createCompany('PT B');
        $this->insertOvertimeRule($other, $this->createOwner($other, 'owner@b.test')->id, '2020-01-01');

        $this->actingAs($this->owner)->get(route('overtime-rules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('overtime-rules/index', false)
                ->has('rules', 3)
                ->where('rules.0.phase', 'akan_datang')
                ->where('rules.0.can_delete', true)
                ->where('rules.1.phase', 'berlaku')
                ->where('rules.1.can_delete', false)
                ->where('rules.1.rounding_mode_label', 'Bulatkan ke terdekat')
                ->where('rules.2.phase', 'lama')
                ->where('rules.2.can_delete', false)
                ->has('modes', 4)
                ->where('defaults.today', now('Asia/Jakarta')->toDateString())
                ->missing('rules.0.company_id'));
    }
}
