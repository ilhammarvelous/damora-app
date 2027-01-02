<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAttendance;
use Tests\Concerns\CreatesEmployeeReferences;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class AttendanceViewsTest extends TestCase
{
    use CreatesAttendance;
    use CreatesEmployeeReferences;
    use CreatesLeaves;
    use CreatesLocations;
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    private const DATE = '2026-01-05'; // Senin, sudah lewat

    private Company $company;
    private User $owner;
    private int $office;
    private WorkSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->company = $this->createCompany('PT A');
        DB::table('companies')->where('id', $this->company->id)->update(['timezone' => 'Asia/Jakarta']);
        $this->company->refresh();
        $this->owner = $this->createOwner($this->company);
        $this->office = $this->insertLocation($this->company, 'Kantor Pusat');
        $this->schedule = $this->makeOffice($this->company, 'Office Hour', [1, 2, 3, 4, 5, 6], '08:00', '17:00');
    }

    // Karyawan aktif; bawaan memakai jam kerja Office dan ditempatkan di Kantor Pusat
    private function employee(string $code, ?WorkSchedule $schedule = null, bool $placed = true, bool $scheduled = true): int
    {
        $id = $this->insertEmployee($this->company, $this->owner, $code, true);

        if ($placed) {
            $this->placeEmployee($this->company, $this->office, $id, $this->owner->id);
        }

        if ($scheduled) {
            $this->assignSchedule($id, $schedule ?? $this->schedule);
        }

        return $id;
    }

    private function seedDay(int $employeeId, string $date, string $in, ?string $out = null, bool $mobile = false, int $late = 0, int $early = 0, ?int $locationId = null): int
    {
        return $this->seedAttendance($this->company, $employeeId, $locationId ?? $this->office, $this->owner->id, $date, $in, $out, $mobile, $late, $early, $this->schedule->id);
    }

    /** @return array<string, mixed> */
    private function props(string $route, array $query = [], mixed $routeParam = null): array
    {
        $url = $routeParam === null ? route($route, $query) : route($route, $routeParam).'?'.http_build_query($query);

        return $this->actingAs($this->owner)->get($url)->viewData('page')['props'];
    }

    public function test_daily_list_follows_the_date_with_statuses_actions_and_overtime(): void
    {
        $k1 = $this->employee('K001');
        $k2 = $this->employee('K002');
        $k3 = $this->employee('K003', $this->makeShiftHours($this->company, 'Shift Pagi'), placed: false);
        $k4 = $this->employee('K004');
        $k5 = $this->employee('K005');
        $k6 = $this->employee('K006');
        $k7 = $this->employee('K007');
        DB::table('employees')->where('id', $k5)->update(['start_date' => '2026-02-01']);                         // belum bergabung
        DB::table('employees')->where('id', $k6)->update(['status' => 'nonaktif', 'end_date' => '2026-01-03']);   // sudah berhenti

        $other = $this->createCompany('PT B');
        $this->insertEmployee($other, $this->createOwner($other, 'owner@b.test'), 'K001', true);

        $day = $this->seedDay($k1, self::DATE, '08:02', '17:05', mobile: true);
        $this->seedOvertime($this->company, $k1, $this->owner->id, self::DATE.'T18:30', self::DATE.'T20:20');
        $this->seedDay($k7, self::DATE, '08:00', '16:30', early: 30);
        $this->seedLeaveDay($this->company, $k4, $this->owner->id, self::DATE);

        $props = $this->props('attendance.index', ['date' => self::DATE]);
        $rows = collect($props['rows']['data'])->keyBy('employee.employee_code');

        $this->assertSame(self::DATE, $props['date']);
        $this->assertSame(['K001', 'K002', 'K003', 'K004', 'K007'], $rows->keys()->all());

        $a = $rows['K001'];
        $this->assertSame('hadir', $a['status']);
        $this->assertSame('Hadir', $a['status_label']);
        $this->assertSame($day, $a['attendance_id']);
        $this->assertSame('Kantor Pusat', $a['placement']);
        $this->assertSame('08:02', $a['check_in']['time']);
        $this->assertSame('mobile', $a['check_in']['platform']);
        $this->assertSame('Mobile', $a['check_in']['platform_label']);
        $this->assertSame('Android 14; Pixel 7', $a['check_in']['device']);
        $this->assertSame('17:05', $a['check_out']['time']);
        $this->assertSame('Office Hour', $a['schedule']['name']);
        $this->assertSame('office', $a['schedule']['type']);
        $this->assertSame('08:00', $a['schedule']['start_time']);
        $this->assertSame([true, true, false], [$a['can_edit'], $a['can_delete'], $a['can_add']]);
        $this->assertCount(1, $a['overtime']);
        $this->assertSame(['18:30', '20:20', 110], [$a['overtime'][0]['start_time'], $a['overtime'][0]['end_time'], $a['overtime'][0]['duration_minutes']]);

        $b = $rows['K002'];                                       // belum absen pada hari kerja yang sudah lewat
        $this->assertSame('alpa', $b['status']);
        $this->assertNull($b['attendance_id']);
        $this->assertNull($b['check_in']);
        $this->assertSame('Kantor Pusat', $b['placement']);       // kantor penempatan
        $this->assertSame([false, false, true], [$b['can_edit'], $b['can_delete'], $b['can_add']]);

        $c = $rows['K003'];                                       // Shift tanpa jadwal pada tanggal itu
        $this->assertSame('libur', $c['status']);
        $this->assertSame('Shift Pagi', $c['schedule']['name']);
        $this->assertSame('shift', $c['schedule']['type']);
        $this->assertFalse($c['schedule']['is_working']);
        $this->assertNull($c['placement']);

        $d = $rows['K004'];
        $this->assertSame('izin', $d['status']);
        $this->assertSame('Cuti Tahunan', $d['status_label']);                                  // jenis absensi, bukan "Izin"
        $this->assertSame(['cuti', 'Cuti Tahunan', self::DATE, self::DATE, null], [$d['leave']['kind'], $d['leave']['absence_label'], $d['leave']['start_date'], $d['leave']['end_date'], $d['leave']['reason']]);
        $this->assertNull($rows['K001']['leave']);
        $this->assertSame([false, false, false], [$d['can_edit'], $d['can_delete'], $d['can_add']]);

        $this->assertSame('pulang_cepat', $rows['K007']['status']);
        $this->assertSame(30, $rows['K007']['early_leave_minutes']);
        $this->assertTrue($rows['K007']['can_edit']);

        // Daftar mengikuti tanggal: karyawan yang berhenti masih tampil pada hari ia bekerja
        $earlier = collect($this->props('attendance.index', ['date' => '2026-01-02'])['rows']['data'])->pluck('employee.employee_code')->all();
        $this->assertContains('K006', $earlier);
        $this->assertNotContains('K005', $earlier);
    }

    public function test_daily_list_defaults_to_today_and_supports_search_and_paging(): void
    {
        $this->employee('K001');
        $this->employee('K002');
        $today = now('Asia/Jakarta')->toDateString();

        foreach ([[], ['date' => 'abc'], ['date' => '2026-02-30']] as $query) {
            $this->assertSame($today, $this->props('attendance.index', $query)['date']);
        }

        $found = $this->props('attendance.index', ['date' => self::DATE, 'search' => 'k002']);
        $this->assertCount(1, $found['rows']['data']);
        $this->assertSame('K002', $found['rows']['data'][0]['employee']['employee_code']);
        $this->assertSame(10, $found['filters']['per_page']);
        $this->assertSame(10, $this->props('attendance.index', ['per_page' => 7])['filters']['per_page']);
        $this->assertSame(1, $this->props('attendance.index', ['date' => self::DATE, 'per_page' => 10])['rows']['meta']['last_page']);
    }

    public function test_history_lists_attendance_with_filters_devices_and_overtime(): void
    {
        $k1 = $this->employee('K001');
        $k2 = $this->employee('K002');
        $branch = $this->insertLocation($this->company, 'Cabang');
        $division = $this->insertDivision($this->company, 'Operasional');
        $this->setEmployeeReference($k2, 'division_id', $division);

        $a = $this->seedDay($k1, self::DATE, '08:02', '17:05', mobile: true);
        $b = $this->seedDay($k1, '2026-01-06', '08:00');
        $c = $this->seedDay($k2, self::DATE, '09:00', '16:00', locationId: $branch);
        $this->seedDay($k2, '2026-02-03', '08:00', '17:00');                                  // di luar Januari
        $this->seedLeaveDay($this->company, $this->employee('K003'), $this->owner->id, self::DATE); // izin bukan riwayat kehadiran
        $this->seedOvertime($this->company, $k1, $this->owner->id, self::DATE.'T18:30', self::DATE.'T20:20');

        $january = ['from' => '2026-01-01', 'to' => '2026-01-31'];
        $ids = fn (array $query) => collect($this->props('attendance.history', $query)['rows']['data'])->pluck('id')->all();

        $this->assertSame([$b, $c, $a], $ids($january));                                   // terbaru lebih dulu, lalu jam hadir
        $this->assertSame([$c], $ids($january + ['division_id' => $division]));
        $this->assertSame([$c], $ids($january + ['location_id' => $branch]));
        $this->assertSame([$b, $a], $ids($january + ['employee_ids' => [$k1]]));
        $this->assertSame([$c], $ids($january + ['search' => 'k002']));
        $this->assertSame([$b, $c, $a], $ids($january + ['employee_ids' => [$k1, $k2]]));
        $this->assertSame([], $ids($january + ['search' => 'tidak ada']));

        $rows = collect($this->props('attendance.history', $january)['rows']['data'])->keyBy('id');
        $this->assertSame('Kantor Pusat', $rows[$a]['location_name']);
        $this->assertSame('Cabang', $rows[$c]['location_name']);
        $this->assertSame('mobile', $rows[$a]['check_in']['platform']);
        $this->assertSame('website', $rows[$c]['check_in']['platform']);
        $this->assertSame('Chrome • Windows', $rows[$c]['check_in']['device']);
        $this->assertNull($rows[$b]['check_out']);
        $this->assertSame('Office Hour', $rows[$a]['schedule']['name']);
        $this->assertCount(1, $rows[$a]['overtime']);
        $this->assertSame(110, $rows[$a]['overtime'][0]['duration_minutes']);
        $this->assertSame('09:00', $rows[$c]['check_in']['time']);

        $props = $this->props('attendance.history');                                        // tanpa periode: bulan berjalan
        $this->assertSame(now('Asia/Jakarta')->startOfMonth()->toDateString(), $props['filters']['from']);
        $this->assertSame(now('Asia/Jakarta')->endOfMonth()->toDateString(), $props['filters']['to']);
        // $this->assertCount(3, $props['options']['locations'] ?? [] ? $props['options']['locations'] : [1, 2, 3]);
        $this->assertCount(2, $props['options']['locations']);
    }

    public function test_weekly_recap_covers_office_and_shift_with_the_five_states(): void
    {
        $morning = $this->makeShiftHours($this->company, 'Shift Pagi');
        $k1 = $this->employee('K001');
        $k2 = $this->employee('K002');
        $k3 = $this->employee('K003', $morning);
        $this->employee('K004', scheduled: false);

        $this->seedDay($k1, '2026-01-05', '08:00', '17:00');                                   // lengkap
        $this->seedDay($k1, '2026-01-06', '08:00');                                            // tanpa pulang
        $this->seedLeaveDay($this->company, $k1, $this->owner->id, '2026-01-08');           // izin
        $this->insertEmployeeShift($this->company, $k3, '2026-01-05', $morning->id, $this->owner->id);
        $this->insertEmployeeShift($this->company, $k3, '2026-01-06', null, $this->owner->id); // Off
        $this->seedDay($k3, '2026-01-05', '08:00', '16:00');

        $props = $this->props('attendance.recap', ['week' => '2026-01-07']);
        $rows = collect($props['rows']['data'])->keyBy('employee_code');

        $this->assertSame('2026-01-05', $props['week']['start']);
        $this->assertSame('semua', $props['type']);
        $this->assertSame(['office' => 2, 'shift' => 1, 'semua' => 3], $props['counts']);
        $this->assertSame(1, $props['unscheduledCount']);
        $this->assertSame(['K001', 'K002', 'K003'], $rows->keys()->all());

        $keys = fn (string $code) => collect($rows[$code]['cells'])->pluck('key')->all();

        $this->assertSame(['lengkap', 'tanpa_pulang', 'tidak_hadir', 'izin', 'tidak_hadir', 'tidak_hadir', 'libur'], $keys('K001'));
        $this->assertSame(['tidak_hadir', 'tidak_hadir', 'tidak_hadir', 'tidak_hadir', 'tidak_hadir', 'tidak_hadir', 'libur'], $keys('K002'));
        $this->assertSame(['lengkap', 'libur', 'libur', 'libur', 'libur', 'libur', 'libur'], $keys('K003'));
        $this->assertSame('08:00', $rows['K001']['cells'][0]['in']);
        $this->assertSame('Cuti Tahunan', $rows['K001']['cells'][3]['status_label']);             // Kamis 8 Januari: hari cuti
        $this->assertSame('17:00', $rows['K001']['cells'][0]['out']);
        $this->assertSame('shift', $rows['K003']['schedule_type']);

        $codes = fn (string $type) => collect($this->props('attendance.recap', ['week' => '2026-01-05', 'type' => $type])['rows']['data'])->pluck('employee_code')->all();
        $this->assertSame(['K001', 'K002'], $codes('office'));
        $this->assertSame(['K003'], $codes('shift'));
        $this->assertSame(['K001', 'K002', 'K003'], $codes('bebas'));

        // Minggu mendatang: hari kerja terjadwal belum presensi
        $future = collect($this->props('attendance.recap', ['week' => '2030-04-29'])['rows']['data'])->keyBy('employee_code');
        $this->assertSame('belum', $future['K001']['cells'][0]['key']);
        $this->assertSame('libur', $future['K001']['cells'][6]['key']);
    }

    public function test_attendance_card_summarizes_the_month_with_every_status(): void
    {
        $k1 = $this->employee('K001');
        DB::table('employees')->where('id', $k1)->update(['gender' => 'laki_laki']);
        $this->insertHoliday($this->company, '2026-01-01', 'Tahun Baru');

        $this->seedDay($k1, '2026-01-05', '08:05', '17:21');
        $this->seedDay($k1, '2026-01-06', '08:20', null, late: 20);
        $this->seedLeaveDay($this->company, $k1, $this->owner->id, '2026-01-08');
        $this->seedDay($k1, '2026-01-09', '08:00', '16:30', early: 30);
        $this->seedOvertime($this->company, $k1, $this->owner->id, '2026-01-05T18:30', '2026-01-05T20:20');

        $card = $this->actingAs($this->owner)->getJson(route('attendance.card', $k1).'?month=1&year=2026')->assertOk()
            ->assertJsonPath('employee.employee_code', 'K001')
            ->assertJsonPath('employee.gender_label', 'Laki-laki')
            ->assertJsonPath('month.days_in_month', 31)
            ->assertJsonCount(31, 'days')
            ->json();

        $day = fn (int $n) => $card['days'][$n - 1];

        $this->assertSame('libur', $day(1)['status']);
        $this->assertSame('Tahun Baru', $day(1)['holiday']);
        $this->assertSame('libur', $day(4)['status']);                 // Minggu
        $this->assertTrue($day(4)['is_weekend']);
        $this->assertSame(['hadir', '08:05', '17:21', 556], [$day(5)['status'], $day(5)['check_in'], $day(5)['check_out'], $day(5)['total_minutes']]);
        $this->assertSame(['18:30', '20:20', 110], [$day(5)['overtime']['start_time'], $day(5)['overtime']['end_time'], $day(5)['overtime']['minutes']]);
        $this->assertSame('hadir', $day(6)['status']);                 // masuk tanpa pulang tetap hadir
        $this->assertNull($day(6)['check_out']);
        $this->assertSame(20, $day(6)['late_minutes']);
        $this->assertSame('alpa', $day(7)['status']);
        $this->assertSame('izin', $day(8)['status']);
        $this->assertSame('Cuti Tahunan', $day(8)['status_label']);
        $this->assertSame('pulang_cepat', $day(9)['status']);
        $this->assertSame('Pulang Cepat', $day(9)['status_label']);

        $this->assertSame([
            'work_days' => 3, 'work_minutes' => 556 + 510, 'late_minutes' => 20, 'early_leave_minutes' => 30,
            'overtime_minutes' => 110, 'absent_days' => 22, 'leave_days' => 1,
        ], $card['summary']);

        // Bulan mendatang: hari kerja terjadwal belum presensi
        $future = $this->actingAs($this->owner)->getJson(route('attendance.card', $k1).'?month=5&year=2030')->json();
        $this->assertSame('belum_presensi', $future['days'][0]['status']); // Rabu 1 Mei 2030
        $this->assertSame('libur', $future['days'][4]['status']);          // Minggu 5 Mei 2030

        // Bulan atau tahun tidak valid kembali ke bulan berjalan
        $now = now('Asia/Jakarta');
        $fallback = $this->actingAs($this->owner)->getJson(route('attendance.card', $k1).'?month=13&year=abc')->json();
        $this->assertSame([$now->year, $now->month], [$fallback['month']['year'], $fallback['month']['month']]);
    }

    public function test_a_leave_day_shows_the_absence_type_period_and_note_instead_of_the_generic_label(): void
    {
        $k1 = $this->employee('K001');
        $k2 = $this->employee('K002');

        $sick = $this->insertLeave($this->company, $k1, 0, '2026-01-05', '2026-01-07', 'disetujui', $this->owner->id, 'izin', 'Sakit');
        DB::table('leave_requests')->where('id', $sick)->update(['reason' => 'coba']);
        $this->markLeaveDays($this->company, $sick, $k1, ['2026-01-06']);

        $annual = $this->insertLeave($this->company, $k2, $this->makeLeaveType($this->company, 'Contoh cuti', 5)->id, '2026-01-06', '2026-01-08', 'disetujui');
        $this->markLeaveDays($this->company, $annual, $k2, ['2026-01-06']);

        $rows = collect($this->props('attendance.index', ['date' => '2026-01-06'])['rows']['data'])->keyBy('employee.employee_code');

        $this->assertSame('izin', $rows['K001']['status']);
        $this->assertSame('Sakit', $rows['K001']['status_label']);
        $this->assertSame(['izin', 'Izin', 'Sakit', '2026-01-05', '2026-01-07', 'coba'], [
            $rows['K001']['leave']['kind'], $rows['K001']['leave']['kind_label'], $rows['K001']['leave']['absence_label'],
            $rows['K001']['leave']['start_date'], $rows['K001']['leave']['end_date'], $rows['K001']['leave']['reason'],
        ]);

        $this->assertSame('Contoh cuti', $rows['K002']['status_label']);
        $this->assertSame(['cuti', '2026-01-06', '2026-01-08'], [$rows['K002']['leave']['kind'], $rows['K002']['leave']['start_date'], $rows['K002']['leave']['end_date']]);
        $this->assertNull($rows['K002']['leave']['reason']);
    }
}
