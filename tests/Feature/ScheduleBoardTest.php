<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class ScheduleBoardTest extends TestCase
{
    use CreatesLocations;
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    private const WEEK = '2030-04-29'; // Senin; bukan minggu berjalan

    private Company $company;
    private User $owner;
    private int $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->location = $this->insertLocation($this->company, 'Kantor Pusat');
    }

    // Karyawan yang ditempatkan di kantor (bawaan Kantor Pusat) dan, bila diberikan, memakai jam kerja tertentu
    private function staff(string $code, $schedule = null, bool $active = true, ?int $location = null, bool $placed = true): int
    {
        $id = $this->insertEmployee($this->company, $this->owner, $code, $active);

        if ($placed) {
            $this->placeEmployee($this->company, $location ?? $this->location, $id, $this->owner->id);
        }

        if ($schedule !== null) {
            $this->assignSchedule($id, $schedule);
        }

        return $id;
    }

    private function board(array $query = [])
    {
        return $this->actingAs($this->owner)->get(route('schedule-board.index', array_merge(['week' => self::WEEK], $query)));
    }

    /** @return array<string, mixed> */
    private function props(array $query = []): array
    {
        return $this->board($query)->viewData('page')['props'];
    }

    public function test_office_tab_shows_the_week_with_default_pattern_holidays_and_totals(): void
    {
        $office = $this->makeOffice($this->company, 'Office Hour'); // Senin sampai Sabtu 08:00-17:00
        $this->staff('K001', $office);
        $this->staff('K002', $office);
        $this->staff('K003', $this->makeShiftHours($this->company, 'Pagi'));
        $this->staff('K004', $office, placed: false);   // tidak ditempatkan di kantor ini
        $this->staff('K005', $office, active: false);   // nonaktif
        $this->staff('K006');                           // aktif tetapi belum punya jam kerja
        $this->insertHoliday($this->company, '2030-05-01', 'Hari Uji', $this->owner->id);

        // Perusahaan lain tidak boleh ikut terhitung
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $otherLocation = $this->insertLocation($other, 'Milik B');
        $foreign = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $this->placeEmployee($other, $otherLocation, $foreign, $otherOwner->id);
        $this->assignSchedule($foreign, $this->makeOffice($other, 'Office B'));
        $this->insertEmployee($other, $otherOwner, 'K099', true); // tanpa jam kerja

        $this->board(['tab' => 'office'])->assertInertia(fn (Assert $page) => $page
            ->component('schedule-board/index', false)
            ->where('location.id', $this->location)
            ->has('locations', 1)
            ->where('tab', 'office')
            ->where('counts', ['office' => 2, 'shift' => 1, 'total' => 3])
            ->where('unscheduledCount', 1)
            ->where('week.start', '2030-04-29')
            ->where('week.end', '2030-05-05')
            ->where('week.previous', '2030-04-22')
            ->where('week.next', '2030-05-06')
            ->where('week.is_current', false)
            ->has('week.days', 7)
            ->where('week.days.0.weekday', 1)
            ->where('week.days.2.holiday', 'Hari Uji')
            ->has('employees.data', 2)
            ->where('employees.data.0.employee_code', 'K001')
            ->where('employees.data.1.employee_code', 'K002')
            ->where('employees.data.0.schedule_name', 'Office Hour')
            ->where('employees.data.0.schedule_type', 'office')
            ->has('employees.data.0.cells', 7)
            ->where('employees.data.0.cells.0.date', '2030-04-29')
            ->where('employees.data.0.cells.0.status', 'shift')
            ->where('employees.data.0.cells.0.source', 'office')
            ->where('employees.data.0.cells.0.schedule_name', 'Office Hour')
            ->where('employees.data.0.cells.0.detail.start_time', '08:00')
            ->where('employees.data.0.cells.0.detail.end_time', '17:00')
            ->where('employees.data.0.cells.0.detail.work_label', '8j 0m')
            ->where('employees.data.0.cells.2.status', 'day_off')
            ->where('employees.data.0.cells.2.reason', 'holiday')
            ->where('employees.data.0.cells.2.holiday', 'Hari Uji')
            ->where('employees.data.0.cells.6.reason', 'non_work_day')
            ->where('employees.data.0.cells.6.reason_label', 'Libur Reguler')
            ->where('employees.data.0.cells.6.detail', null)
            ->where('totals.2030-04-29', ['working' => 2, 'off' => 0])
            ->where('totals.2030-05-01', ['working' => 0, 'off' => 2])
            ->where('totals.2030-05-04', ['working' => 2, 'off' => 0])
            ->where('totals.2030-05-05', ['working' => 0, 'off' => 2])
            ->missing('employees.data.0.company_id'));
    }

    public function test_shift_tab_shows_only_approved_cells_and_marks_the_rest_unscheduled(): void
    {
        $morning = $this->makeShiftHours($this->company, 'Pagi');
        $a = $this->staff('K001', $morning);
        $this->staff('K002', $this->makeOffice($this->company, 'Office Hour'));

        $this->insertEmployeeShift($this->company, $a, '2030-04-30', $morning->id, $this->owner->id);
        $this->insertEmployeeShift($this->company, $a, '2030-05-01', null, $this->owner->id); // libur (Off)

        $this->board(['tab' => 'shift'])->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'shift')
            ->where('counts', ['office' => 1, 'shift' => 1, 'total' => 2])
            ->has('employees.data', 1)
            ->where('employees.data.0.employee_code', 'K001')
            ->where('employees.data.0.schedule_type', 'shift')
            ->where('employees.data.0.cells.0.status', 'none')
            ->where('employees.data.0.cells.0.reason', 'no_schedule')
            ->where('employees.data.0.cells.0.reason_label', 'Belum Dijadwalkan')
            ->where('employees.data.0.cells.1.status', 'shift')
            ->where('employees.data.0.cells.1.source', 'shift')
            ->where('employees.data.0.cells.1.schedule_name', 'Pagi')
            ->where('employees.data.0.cells.1.detail.start_time', '08:00')
            ->where('employees.data.0.cells.1.detail.work_label', '7j 0m')
            ->where('employees.data.0.cells.2.status', 'day_off')
            ->where('employees.data.0.cells.2.reason', 'shift_off')
            ->where('employees.data.0.cells.2.reason_label', 'Libur (Off)')
            ->where('totals.2030-04-29', ['working' => 0, 'off' => 0])
            ->where('totals.2030-04-30', ['working' => 1, 'off' => 0])
            ->where('totals.2030-05-01', ['working' => 0, 'off' => 1]));
    }

    public function test_pagination_per_page_and_search_with_totals_covering_everyone(): void
    {
        $office = $this->makeOffice($this->company, 'Office Hour');
        foreach (range(1, 12) as $i) {
            $this->staff('K'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), $office);
        }

        $first = $this->props(['per_page' => 10]);
        $this->assertCount(10, $first['employees']['data']);
        $this->assertSame(12, $first['employees']['meta']['total']);
        $this->assertSame(2, $first['employees']['meta']['last_page']);
        $this->assertSame(10, $first['filters']['per_page']);
        $this->assertSame(12, $first['counts']['office']);

        // Baris total mencakup seluruh karyawan, bukan hanya halaman yang tampil
        $second = $this->props(['per_page' => 10, 'page' => 2]);
        $this->assertCount(2, $second['employees']['data']);
        $this->assertSame('K011', $second['employees']['data'][0]['employee_code']);
        $this->assertCount(7, $second['employees']['data'][0]['cells']);
        $this->assertSame(12, $second['totals']['2030-04-29']['working']);

        // Jumlah per halaman di luar pilihan kembali ke 25
        $this->assertSame(25, $this->props(['per_page' => 7])['filters']['per_page']);

        $found = $this->props(['search' => 'k005']);
        $this->assertCount(1, $found['employees']['data']);
        $this->assertSame('K005', $found['employees']['data'][0]['employee_code']);
        $this->assertSame(1, $found['totals']['2030-04-29']['working']);
        $this->assertSame(12, $found['counts']['office']); // jumlah tab tidak ikut pencarian
        $this->assertSame('k005', $found['filters']['search']);
    }

    public function test_location_is_picked_from_the_query_and_falls_back_safely(): void
    {
        $office = $this->makeOffice($this->company, 'Office Hour');
        $cabang = $this->insertLocation($this->company, 'Cabang');
        $closed = $this->insertLocation($this->company, 'Tutup', 'atur_lokasi', false);
        $this->staff('K001', $office, location: $cabang);
        $this->staff('K002', $office); // di Kantor Pusat

        $foreign = $this->insertLocation($this->createCompany('PT B'), 'Milik B');

        $default = $this->props();
        $this->assertSame($cabang, $default['location']['id']); // kantor aktif pertama menurut nama
        $this->assertSame(['Cabang', 'Kantor Pusat', 'Tutup'], array_column($default['locations'], 'name'));
        $this->assertSame('K001', $default['employees']['data'][0]['employee_code']);

        $main = $this->props(['location_id' => $this->location]);
        $this->assertSame($this->location, $main['location']['id']);
        $this->assertSame('K002', $main['employees']['data'][0]['employee_code']);

        $this->assertSame($closed, $this->props(['location_id' => $closed])['location']['id']);

        foreach ([999999, $foreign, 'abc'] as $id) {
            $this->assertSame($cabang, $this->props(['location_id' => $id])['location']['id'], (string) $id);
        }
    }

    public function test_default_week_is_the_current_week_and_invalid_input_is_ignored(): void
    {
        $this->staff('K001', $this->makeOffice($this->company));
        $monday = now('Asia/Jakarta')->startOfWeek()->toDateString();

        foreach ([[], ['week' => 'abc'], ['week' => '2026-02-30'], ['week' => '1999-01-04']] as $query) {
            $props = $this->actingAs($this->owner)->get(route('schedule-board.index', $query))->viewData('page')['props'];

            $this->assertSame($monday, $props['week']['start']);
            $this->assertTrue($props['week']['is_current']);
        }

        // Tanggal mana pun di minggu itu menuju Senin yang sama
        $this->assertSame('2030-04-29', $this->props(['week' => '2030-05-03'])['week']['start']);
        $this->assertSame('office', $this->props(['tab' => 'bebas'])['tab']);
    }

    public function test_company_without_any_office_gets_an_empty_board(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertEmployee($other, $otherOwner, 'K001', true); // tanpa jam kerja

        $this->actingAs($otherOwner)->get(route('schedule-board.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('schedule-board/index', false)
                ->where('location', null)
                ->where('locations', [])
                ->where('counts', ['office' => 0, 'shift' => 0, 'total' => 0])
                ->where('employees.data', [])
                ->where('unscheduledCount', 1)
                ->has('week.days', 7));
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('schedule-board.index'))->assertForbidden();

        auth()->logout();
        $this->get(route('schedule-board.index'))->assertRedirect();
    }
}
