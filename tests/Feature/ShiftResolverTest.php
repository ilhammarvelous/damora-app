<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Services\Schedule\ShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\Concerns\CreatesSchedules;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

// Kalender uji: 1 Maret 2026 hari Minggu, 2 Maret Senin, 3 Maret Selasa, 7 Maret Sabtu
class ShiftResolverTest extends TestCase
{
    use CreatesSchedules;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private ShiftResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->resolver = new ShiftResolver();
    }

    private function employee(string $code = 'K001'): Employee
    {
        return $this->employeeModel($this->insertEmployee($this->company, $this->owner, $code));
    }

    private function roster(Employee $employee, string $date, ?int $scheduleId): void
    {
        $roster = new ShiftRoster();
        $roster->forceFill([
            'company_id' => $this->company->id, 'employee_id' => $employee->id,
            'work_date' => $date, 'schedule_id' => $scheduleId, 'created_by' => $this->owner->id,
        ])->save();
    }

    public function test_default_shift_applies_on_work_days(): void
    {
        $default = $this->makeShift($this->company, 'Default', default: true);
        $employee = $this->employee();

        $result = $this->resolver->resolve($employee, '2026-03-02');

        $this->assertSame('shift', $result->status);
        $this->assertSame('default', $result->source);
        $this->assertSame($default->id, $result->scheduleId());
        $this->assertTrue($result->isWorking());
    }

    public function test_non_work_day_and_holiday_become_day_off(): void
    {
        $default = $this->makeShift($this->company, 'Default', default: true);
        $this->makeHoliday($this->company, '2026-03-03', 'Libur Uji');
        $employee = $this->employee();

        $saturday = $this->resolver->resolve($employee, '2026-03-07');
        $this->assertSame('day_off', $saturday->status);
        $this->assertSame('non_work_day', $saturday->reason);
        $this->assertSame('default', $saturday->source);

        $holiday = $this->resolver->resolve($employee, '2026-03-03');
        $this->assertSame('day_off', $holiday->status);
        $this->assertSame('holiday', $holiday->reason);
        $this->assertSame('Libur Uji', $holiday->holidayName);
        $this->assertSame($default->id, $holiday->scheduleId());
    }

    public function test_individual_beats_group_and_group_beats_default(): void
    {
        $default = $this->makeShift($this->company, 'Default', default: true);
        $forGroup = $this->makeShift($this->company, 'Kelompok');
        $forEmployee = $this->makeShift($this->company, 'Individu');
        $employee = $this->employee();
        $group = $this->makeGroup($this->company);
        $this->addMember($group->id, $employee->id);

        $this->assertSame('default', $this->resolver->resolve($employee, '2026-03-02')->source);

        $this->makeAssignment($this->company, $forGroup, null, $group->id, '2026-01-01');
        $result = $this->resolver->resolve($employee, '2026-03-02');
        $this->assertSame('group', $result->source);
        $this->assertSame($forGroup->id, $result->scheduleId());

        $this->makeAssignment($this->company, $forEmployee, $employee->id, null, '2026-01-01');
        $result = $this->resolver->resolve($employee, '2026-03-02');
        $this->assertSame('individual', $result->source);
        $this->assertSame($forEmployee->id, $result->scheduleId());
    }

    public function test_latest_group_assignment_wins_then_highest_id(): void
    {
        $this->makeShift($this->company, 'Default', default: true);
        $employee = $this->employee();
        $s1 = $this->makeShift($this->company, 'S1');
        $s2 = $this->makeShift($this->company, 'S2');
        $s3 = $this->makeShift($this->company, 'S3');
        $g1 = $this->makeGroup($this->company, 'G1');
        $g2 = $this->makeGroup($this->company, 'G2');
        $g3 = $this->makeGroup($this->company, 'G3');
        foreach ([$g1, $g2, $g3] as $group) {
            $this->addMember($group->id, $employee->id);
        }

        $this->makeAssignment($this->company, $s1, null, $g1->id, '2026-01-01');
        $this->makeAssignment($this->company, $s2, null, $g2->id, '2026-02-01');

        $this->assertSame($s2->id, $this->resolver->resolve($employee, '2026-03-02')->scheduleId()); // mulai paling baru

        $this->makeAssignment($this->company, $s3, null, $g3->id, '2026-02-01');

        $this->assertSame($s3->id, $this->resolver->resolve($employee, '2026-03-02')->scheduleId()); // sama-sama mulai 1 Feb, ID lebih besar
    }

    public function test_assignment_boundaries_are_inclusive(): void
    {
        $default = $this->makeShift($this->company, 'Default', default: true);
        $special = $this->makeShift($this->company, 'Khusus');
        $employee = $this->employee();
        $this->makeAssignment($this->company, $special, $employee->id, null, '2026-03-03', '2026-03-05');

        $this->assertSame($default->id, $this->resolver->resolve($employee, '2026-03-02')->scheduleId());
        $this->assertSame($special->id, $this->resolver->resolve($employee, '2026-03-03')->scheduleId());
        $this->assertSame($special->id, $this->resolver->resolve($employee, '2026-03-05')->scheduleId());
        $this->assertSame($default->id, $this->resolver->resolve($employee, '2026-03-06')->scheduleId());
    }

    public function test_roster_beats_everything_including_holiday_and_non_work_day(): void
    {
        $this->makeShift($this->company, 'Default', default: true);
        $special = $this->makeShift($this->company, 'Khusus');
        $this->makeHoliday($this->company, '2026-03-03', 'Libur Uji');
        $employee = $this->employee();
        $this->makeAssignment($this->company, $special, $employee->id, null, '2026-01-01');

        $this->roster($employee, '2026-03-03', $special->id); // hari libur nasional
        $this->roster($employee, '2026-03-07', $special->id); // Sabtu
        $this->roster($employee, '2026-03-02', null);          // libur karena roster

        $holiday = $this->resolver->resolve($employee, '2026-03-03');
        $this->assertSame('shift', $holiday->status);
        $this->assertSame('roster', $holiday->source);

        $this->assertSame('shift', $this->resolver->resolve($employee, '2026-03-07')->status);

        $off = $this->resolver->resolve($employee, '2026-03-02');
        $this->assertSame('day_off', $off->status);
        $this->assertSame('roster', $off->reason);
        $this->assertSame('roster', $off->source);
    }

    public function test_dates_outside_employment_have_no_schedule(): void
    {
        $default = $this->makeShift($this->company, 'Default', default: true);
        $employee = $this->employee();
        DB::table('employees')->where('id', $employee->id)->update(['start_date' => '2026-03-10', 'end_date' => '2026-03-20']);
        $employee = $this->employeeModel($employee->id);
        $this->roster($employee, '2026-03-09', $default->id);

        $before = $this->resolver->resolve($employee, '2026-03-09');
        $this->assertSame('none', $before->status);
        $this->assertSame('not_employed', $before->reason);

        $this->assertSame('shift', $this->resolver->resolve($employee, '2026-03-10')->status);
        $this->assertSame('shift', $this->resolver->resolve($employee, '2026-03-20')->status);
        $this->assertSame('not_employed', $this->resolver->resolve($employee, '2026-03-23')->reason);
    }

    public function test_no_schedule_when_company_has_no_default(): void
    {
        $employee = $this->employee();

        $result = $this->resolver->resolve($employee, '2026-03-02');

        $this->assertSame('none', $result->status);
        $this->assertSame('no_schedule', $result->reason);
        $this->assertFalse($result->isWorking());
    }

    public function test_data_from_other_company_never_leaks(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->makeShift($other, 'Default B', default: true);
        $this->makeHoliday($other, '2026-03-02', 'Libur B');
        $employee = $this->employee();

        // Perusahaan A belum punya shift default: shift default perusahaan B tidak boleh terpakai
        $this->assertSame('none', $this->resolver->resolve($employee, '2026-03-02')->status);

        $mine = $this->makeShift($this->company, 'Default A', default: true);
        $result = $this->resolver->resolve($employee, '2026-03-02');

        $this->assertSame('shift', $result->status); // libur milik B tidak berlaku
        $this->assertSame($mine->id, $result->scheduleId());
        $this->assertNotNull($otherOwner);
    }

    public function test_range_matches_single_results_and_uses_a_fixed_number_of_queries(): void
    {
        $default = $this->makeShift($this->company, 'Default', default: true);
        $special = $this->makeShift($this->company, 'Khusus');
        $this->makeHoliday($this->company, '2026-03-17', 'Libur Uji');
        $group = $this->makeGroup($this->company);

        $employees = collect();
        foreach (['K001', 'K002', 'K003', 'K004', 'K005'] as $code) {
            $employee = $this->employee($code);
            $this->addMember($group->id, $employee->id);
            $employees->push($employee);
        }

        $this->makeAssignment($this->company, $special, null, $group->id, '2026-03-10', '2026-03-12');
        $this->roster($employees[0], '2026-03-05', null);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $range = $this->resolver->resolveRange($employees, '2026-03-01', '2026-03-31');

        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(9, $queries, "Jumlah query harus tetap (dipakai {$queries}).");
        $this->assertCount(5, $range);
        $this->assertCount(31, $range[$employees[0]->id]);

        foreach (['2026-03-05', '2026-03-11', '2026-03-17', '2026-03-22'] as $date) {
            $single = $this->resolver->resolve($employees[0], $date);
            $batch = $range[$employees[0]->id][$date];

            $this->assertSame($single->status, $batch->status);
            $this->assertSame($single->source, $batch->source);
            $this->assertSame($single->reason, $batch->reason);
            $this->assertSame($single->scheduleId(), $batch->scheduleId());
        }

        $this->assertSame($special->id, $range[$employees[1]->id]['2026-03-11']->scheduleId());
        $this->assertSame('roster', $range[$employees[0]->id]['2026-03-05']->reason);
        $this->assertSame('holiday', $range[$employees[2]->id]['2026-03-17']->reason);
        $this->assertSame($default->id, $range[$employees[3]->id]['2026-03-18']->scheduleId());
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->makeShift($this->company, 'Default', default: true);
        $employee = $this->employee();

        $this->assertSame([], $this->resolver->resolveRange(collect(), '2026-03-01', '2026-03-31'));

        try {
            $this->resolver->resolveRange(collect([$employee]), '2026-03-31', '2026-03-01');
            $this->fail('Rentang terbalik seharusnya ditolak.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->resolver->resolveRange(collect([$employee]), '2026-01-01', '2027-12-31');
            $this->fail('Rentang terlalu panjang seharusnya ditolak.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->employeeModel($this->insertEmployee($other, $otherOwner, 'K001'));

        $this->expectException(LogicException::class);
        $this->resolver->resolveRange(collect([$employee, $foreign]), '2026-03-01', '2026-03-02');
    }
}
