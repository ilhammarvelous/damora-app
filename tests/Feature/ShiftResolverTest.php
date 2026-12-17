<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Services\Schedule\ResolvedShift;
use App\Services\Schedule\ShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class ShiftResolverTest extends TestCase
{
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private ShiftResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->resolver = app(ShiftResolver::class);
    }

    // 2026-12-07 adalah hari Senin
    private function employee(string $code = 'K001', $schedule = null, array $override = []): Employee
    {
        $id = $this->insertEmployee($this->company, $this->owner, $code, true);

        if ($schedule !== null) {
            $this->assignSchedule($id, $schedule);
        }

        if ($override !== []) {
            DB::table('employees')->where('id', $id)->update($override);
        }

        return Employee::withoutGlobalScopes()->findOrFail($id);
    }

    private function week(Employee $employee, string $from = '2026-12-07', string $to = '2026-12-13'): array
    {
        return $this->resolver->resolveRange(collect([$employee]), $from, $to)[$employee->id];
    }

    public function test_office_employee_follows_the_weekly_pattern(): void
    {
        $office = $this->makeOffice($this->company); // Senin sampai Sabtu 08:00-17:00
        $week = $this->week($this->employee('K001', $office));

        $this->assertCount(7, $week);

        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12'] as $date) {
            $result = $week[$date];
            $this->assertTrue($result->isWorking(), $date);
            $this->assertSame(ResolvedShift::SOURCE_OFFICE, $result->source);
            $this->assertSame($office->id, $result->scheduleId());
            $this->assertSame('08:00', $result->day->hm('start_time'));
            $this->assertSame('17:00', $result->day->hm('end_time'));
            $this->assertSame(480, $result->day->work_minutes);
        }

        $sunday = $week['2026-12-13'];
        $this->assertSame(ResolvedShift::DAY_OFF, $sunday->status);
        $this->assertSame('non_work_day', $sunday->reason);
        $this->assertFalse($sunday->isWorking());
        $this->assertSame($office->id, $sunday->scheduleId());
    }

    public function test_national_holiday_turns_an_office_work_day_into_a_day_off(): void
    {
        $this->insertHoliday($this->company, '2026-12-09', 'Hari Raya', $this->owner->id);
        $result = $this->week($this->employee('K001', $this->makeOffice($this->company)))['2026-12-09'];

        $this->assertSame(ResolvedShift::DAY_OFF, $result->status);
        $this->assertSame('holiday', $result->reason);
        $this->assertSame('Hari Raya', $result->holidayName);
        $this->assertFalse($result->isWorking());
    }

    public function test_holiday_of_another_company_is_ignored(): void
    {
        $other = $this->createCompany('PT B');
        $this->createOwner($other, 'owner@b.test');
        $this->insertHoliday($other, '2026-12-09', 'Milik B');

        $this->assertTrue($this->week($this->employee('K001', $this->makeOffice($this->company)))['2026-12-09']->isWorking());
    }

    public function test_employee_without_a_schedule_has_none(): void
    {
        $result = $this->week($this->employee())['2026-12-07'];

        $this->assertSame(ResolvedShift::NONE, $result->status);
        $this->assertSame('no_schedule', $result->reason);
        $this->assertNull($result->scheduleId());
        $this->assertFalse($result->isWorking());
    }

    public function test_dates_outside_the_employment_period_are_not_employed(): void
    {
        $office = $this->makeOffice($this->company);
        $week = $this->week($this->employee('K001', $office, ['start_date' => '2026-12-09', 'end_date' => '2026-12-11']));

        foreach (['2026-12-07', '2026-12-08', '2026-12-12', '2026-12-13'] as $date) {
            $this->assertSame(ResolvedShift::NONE, $week[$date]->status, $date);
            $this->assertSame('not_employed', $week[$date]->reason, $date);
        }

        foreach (['2026-12-09', '2026-12-10', '2026-12-11'] as $date) {
            $this->assertTrue($week[$date]->isWorking(), $date);
        }
    }

    public function test_shift_employee_uses_only_the_approved_per_date_schedule(): void
    {
        $morning = $this->makeShiftHours($this->company, 'Pagi');
        $night = $this->makeShiftHours($this->company, 'Malam', '22:00', '06:00', '01:00', '02:00');
        $employee = $this->employee('K001', $morning);

        $this->insertHoliday($this->company, '2026-12-10', 'Cuti Bersama', $this->owner->id);
        $this->insertHoliday($this->company, '2026-12-11', 'Libur Khusus', $this->owner->id);
        $this->insertEmployeeShift($this->company, $employee->id, '2026-12-07', $morning->id, $this->owner->id);
        $this->insertEmployeeShift($this->company, $employee->id, '2026-12-08', null, $this->owner->id);          // Off
        $this->insertEmployeeShift($this->company, $employee->id, '2026-12-11', $night->id, $this->owner->id);   // isian eksplisit di hari libur

        $week = $this->week($employee);

        $working = $week['2026-12-07'];
        $this->assertTrue($working->isWorking());
        $this->assertSame(ResolvedShift::SOURCE_SHIFT, $working->source);
        $this->assertSame($morning->id, $working->scheduleId());
        $this->assertSame(420, $working->day->work_minutes);

        $off = $week['2026-12-08'];
        $this->assertSame(ResolvedShift::DAY_OFF, $off->status);
        $this->assertSame('shift_off', $off->reason);

        $this->assertSame(ResolvedShift::NONE, $week['2026-12-09']->status); // belum dijadwalkan
        $this->assertSame('no_schedule', $week['2026-12-09']->reason);

        $holiday = $week['2026-12-10'];                                      // libur nasional tanpa isian
        $this->assertSame('holiday', $holiday->reason);
        $this->assertSame('Cuti Bersama', $holiday->holidayName);

        $override = $week['2026-12-11'];                                     // isian eksplisit menang atas hari libur
        $this->assertTrue($override->isWorking());
        $this->assertSame($night->id, $override->scheduleId());
        $this->assertTrue($override->day->crosses_midnight);
        $this->assertSame(420, $override->day->work_minutes);
    }

    public function test_range_resolves_many_employees_with_a_constant_number_of_queries(): void
    {
        $office = $this->makeOffice($this->company);
        $shift = $this->makeShiftHours($this->company);
        $first = $this->employee('K001', $office);

        DB::enableQueryLog();
        $this->resolver->resolveRange(collect([$first]), '2026-12-07', '2026-12-13');
        $single = count(DB::getQueryLog());

        $many = collect([$first, $this->employee('K002', $office), $this->employee('K003', $shift), $this->employee('K004')]);
        DB::flushQueryLog();
        $result = $this->resolver->resolveRange($many, '2026-12-07', '2026-12-13');
        $multiple = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($single, $multiple);
        $this->assertCount(4, $result);

        foreach ($result as $byDate) {
            $this->assertCount(7, $byDate);
        }

        $this->assertTrue($result[$many[1]->id]['2026-12-07']->isWorking());
        $this->assertSame('no_schedule', $result[$many[2]->id]['2026-12-07']->reason);
        $this->assertSame('no_schedule', $result[$many[3]->id]['2026-12-07']->reason);
    }

    public function test_resolve_returns_a_single_day(): void
    {
        $office = $this->makeOffice($this->company);
        $employee = $this->employee('K001', $office);

        $this->assertTrue($this->resolver->resolve($employee, '2026-12-07')->isWorking());
        $this->assertSame('non_work_day', $this->resolver->resolve($employee, '2026-12-13')->reason);
    }

    public function test_empty_collection_and_mixed_companies_and_bad_ranges(): void
    {
        $this->assertSame([], $this->resolver->resolveRange(collect(), '2026-12-07', '2026-12-13'));

        $other = $this->createCompany('PT B');
        $foreign = Employee::withoutGlobalScopes()->findOrFail($this->insertEmployee($other, $this->createOwner($other, 'owner@b.test'), 'K001', true));

        try {
            $this->resolver->resolveRange(collect([$this->employee(), $foreign]), '2026-12-07', '2026-12-07');
            $this->fail('Seharusnya melempar LogicException.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $employee = $this->employee('K002');

        foreach ([['abc', '2026-12-07'], ['2026-12-10', '2026-12-07'], ['2026-01-01', '2027-02-05']] as [$from, $to]) {
            try {
                $this->resolver->resolveRange(collect([$employee]), $from, $to);
                $this->fail("Rentang {$from} sampai {$to} seharusnya ditolak.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        // 400 hari masih diterima
        $this->assertCount(400, $this->resolver->resolveRange(collect([$employee]), '2026-01-01', '2027-02-04')[$employee->id]);
    }
}
