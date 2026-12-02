<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Services\Assignments\AssignmentStaffing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AssignmentTest extends TestCase
{
    use CreatesTenants;
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private Company $company;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
    }

    private function sales(string $code, bool $active = true, ?Company $company = null, ?User $uploader = null): int
    {
        return $this->insertEmployee($company ?? $this->company, $uploader ?? $this->owner, $code, active: $active, category: 'sales_lapangan');
    }

    // Waktu lokal (Asia/Jakarta) untuk isian formulir: hari ini + $days, jam $time
    private function local(int $days, string $time): string
    {
        return now(self::TZ)->addDays($days)->format('Y-m-d').'T'.$time;
    }

    /** @param list<int> $employeeIds */
    private function payload(array $employeeIds, array $override = []): array
    {
        return array_merge([
            'title' => 'Kunjungan Toko Makmur',
            'description' => 'Survei stok dan display.',
            'address' => 'Jl. Contoh No. 1, Surabaya',
            'latitude' => -7.257472,
            'longitude' => 112.752088,
            'radius_m' => 100,
            'start_at' => $this->local(1, '08:00'),
            'end_at' => $this->local(1, '17:00'),
            'employee_ids' => $employeeIds,
        ], $override);
    }

    private function store(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('assignments.store'), $payload);
    }

    private function update(int $id, array $payload)
    {
        return $this->actingAs($this->owner)->put(route('assignments.update', $id), $payload);
    }

    // Menyimpan penugasan langsung ke basis data (tanpa melewati formulir)
    /** @param list<int> $employeeIds */
    private function insertAssignment(array $override = [], array $employeeIds = [], ?Company $company = null, ?User $creator = null): int
    {
        $company ??= $this->company;
        $creator ??= $this->owner;
        $start = Carbon::now('UTC')->addDay();

        $id = DB::table('assignments')->insertGetId(array_merge([
            'company_id' => $company->id,
            'title' => 'Penugasan Uji',
            'latitude' => -7.25,
            'longitude' => 112.75,
            'radius_m' => 100,
            'start_at' => $start->format('c'),
            'end_at' => $start->copy()->addHours(9)->format('c'),
            'status' => 'ditugaskan',
            'created_by' => $creator->id,
        ], $override));

        foreach ($employeeIds as $employeeId) {
            DB::table('assignment_employees')->insert(['assignment_id' => $id, 'employee_id' => $employeeId, 'status' => 'ditugaskan']);
        }

        return $id;
    }

    private function pivotIds(int $assignmentId): array
    {
        return DB::table('assignment_employees')->where('assignment_id', $assignmentId)->orderBy('employee_id')->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_owner_can_create_assignment_with_sales_audit_and_utc_times(): void
    {
        $a = $this->sales('K001');
        $b = $this->sales('K002');

        $this->store($this->payload([$a, $b]))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Penugasan berhasil ditambahkan.');

        $row = DB::table('assignments')->first();
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame('ditugaskan', $row->status);
        $this->assertSame($this->owner->id, $row->created_by);
        $this->assertSame('Kunjungan Toko Makmur', $row->title);
        $this->assertSame(100, $row->radius_m);
        $this->assertSame('01:00', Carbon::parse($row->start_at)->utc()->format('H:i')); // 08.00 WIB = 01.00 UTC
        $this->assertSame('10:00', Carbon::parse($row->end_at)->utc()->format('H:i'));   // 17.00 WIB = 10.00 UTC

        $this->assertSame([$a, $b], $this->pivotIds($row->id));
        $this->assertSame(2, DB::table('assignment_employees')->where('assignment_id', $row->id)->where('status', 'ditugaskan')->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Assignment', 'entity_id' => $row->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_company_status_and_creator_from_input_are_ignored(): void
    {
        $other = $this->createCompany('PT B');
        $a = $this->sales('K001');

        $this->store($this->payload([$a], ['company_id' => $other->id, 'status' => 'selesai', 'created_by' => 999]))->assertRedirect();

        $this->assertDatabaseHas('assignments', ['company_id' => $this->company->id, 'status' => 'ditugaskan', 'created_by' => $this->owner->id]);
        $this->assertDatabaseMissing('assignments', ['company_id' => $other->id]);
    }

    public function test_invalid_input_is_rejected_without_creating_anything(): void
    {
        $a = $this->sales('K001');
        $post = fn (array $override) => $this->store($this->payload([$a], $override));

        $post(['title' => ''])->assertSessionHasErrors('title');
        $post(['title' => str_repeat('a', 151)])->assertSessionHasErrors('title');
        $post(['latitude' => 120])->assertSessionHasErrors('latitude');
        $post(['longitude' => 'abc'])->assertSessionHasErrors('longitude');
        $post(['radius_m' => 5])->assertSessionHasErrors('radius_m');
        $post(['radius_m' => 5000])->assertSessionHasErrors('radius_m');
        $post(['start_at' => '02/12/2026 08:00'])->assertSessionHasErrors('start_at');
        $post(['start_at' => $this->local(1, '25:00')])->assertSessionHasErrors('start_at');
        $post(['end_at' => $this->local(1, '07:00')])->assertSessionHasErrors('end_at');   // sebelum waktu mulai
        $post(['end_at' => $this->local(1, '08:00')])->assertSessionHasErrors('end_at');   // sama dengan waktu mulai
        $post(['end_at' => $this->local(40, '08:00')])->assertSessionHasErrors('end_at');  // lebih dari 31 hari
        $this->store($this->payload([]))->assertSessionHasErrors('employee_ids');
        $this->store($this->payload([$a, $a]))->assertSessionHasErrors('employee_ids.1');

        $this->assertDatabaseCount('assignments', 0);
        $this->assertDatabaseCount('assignment_employees', 0);
    }

    public function test_past_dates_are_rejected_but_today_is_allowed(): void
    {
        $a = $this->sales('K001');

        $this->store($this->payload([$a], ['start_at' => $this->local(-1, '08:00'), 'end_at' => $this->local(-1, '17:00')]))
            ->assertSessionHasErrors(['start_at', 'end_at']);
        $this->assertDatabaseCount('assignments', 0);

        // Mulai sejak awal hari ini dan selesai besok: tanggal mulai hari ini boleh
        $this->store($this->payload([$a], ['start_at' => $this->local(0, '00:00'), 'end_at' => $this->local(1, '23:59')]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('assignments', 1);
    }

    public function test_only_active_field_sales_of_same_company_can_be_assigned(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $office = $this->insertEmployee($this->company, $this->owner, 'K010', active: true); // staf kantor
        $inactive = $this->sales('K011', active: false);
        $foreign = $this->sales('K012', true, $other, $otherOwner);
        $good = $this->sales('K001');

        $this->store($this->payload([$office]))->assertSessionHasErrors('employee_ids');
        $this->store($this->payload([$inactive]))->assertSessionHasErrors('employee_ids');
        $this->store($this->payload([$foreign]))->assertSessionHasErrors('employee_ids');
        $this->store($this->payload([999999]))->assertSessionHasErrors('employee_ids');
        $this->store($this->payload([$good, $office]))->assertSessionHasErrors('employee_ids'); // satu yang salah menggagalkan semuanya

        $this->assertDatabaseCount('assignments', 0);
        $this->assertDatabaseCount('assignment_employees', 0);
    }

    public function test_overlapping_assignment_gives_a_warning_but_is_allowed(): void
    {
        $a = $this->sales('K001');
        $b = $this->sales('K002');

        $this->store($this->payload([$a], ['title' => 'Kunjungan Pertama']))->assertSessionHas('success', 'Penugasan berhasil ditambahkan.');

        $this->store($this->payload([$a, $b], ['title' => 'Kunjungan Kedua', 'start_at' => $this->local(1, '14:00'), 'end_at' => $this->local(1, '18:00')]))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'juga bertugas')
                && str_contains($message, 'Kunjungan Pertama')
                && str_contains($message, 'K001')
                && ! str_contains($message, 'K002'));

        // Tidak bertabrakan: tanpa peringatan
        $this->store($this->payload([$a], ['title' => 'Kunjungan Ketiga', 'start_at' => $this->local(3, '08:00'), 'end_at' => $this->local(3, '17:00')]))
            ->assertSessionHas('success', 'Penugasan berhasil ditambahkan.');

        // Penugasan yang dibatalkan tidak dihitung sebagai tabrakan
        $first = (int) DB::table('assignments')->where('title', 'Kunjungan Pertama')->value('id');
        DB::table('assignments')->where('id', $first)->update(['status' => 'dibatalkan']);
        $this->store($this->payload([$a], ['title' => 'Kunjungan Keempat']))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Kunjungan Kedua') && ! str_contains($message, 'Kunjungan Pertama'));

        $this->assertDatabaseCount('assignments', 4);
    }

    public function test_owner_can_update_details_and_change_sales_with_audit(): void
    {
        $a = $this->sales('K001');
        $b = $this->sales('K002');
        $c = $this->sales('K003');
        $this->store($this->payload([$a, $b]))->assertSessionHasNoErrors();
        $id = (int) DB::table('assignments')->value('id');

        $this->update($id, $this->payload([$b, $c], ['title' => 'Judul Baru', 'description' => null, 'latitude' => -7.3, 'radius_m' => 150]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assignments', ['id' => $id, 'title' => 'Judul Baru', 'description' => null, 'radius_m' => 150]);
        $this->assertSame([$b, $c], $this->pivotIds($id));

        $log = DB::table('audit_logs')->where('entity_type', 'Assignment')->where('entity_id', $id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Judul Baru', $log->new_value);
        $this->assertStringContainsString('added_employee_ids', $log->new_value);
        $this->assertStringContainsString('removed_employee_ids', $log->new_value);
    }

    public function test_unchanged_update_does_not_write_audit(): void
    {
        $a = $this->sales('K001');
        $this->store($this->payload([$a]))->assertSessionHasNoErrors();
        $id = (int) DB::table('assignments')->value('id');

        $this->update($id, $this->payload([$a]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $id, 'entity_type' => 'Assignment', 'action' => 'ubah']);
    }

    public function test_location_and_time_are_locked_once_a_sales_has_attended(): void
    {
        $a = $this->sales('K001');
        $b = $this->sales('K002');
        $this->store($this->payload([$a, $b]))->assertSessionHasNoErrors();
        $id = (int) DB::table('assignments')->value('id');
        DB::table('assignment_employees')->where('assignment_id', $id)->where('employee_id', $a)->update(['status' => 'tiba', 'arrived_at' => now()]);

        // Titik, radius, dan waktu dikunci
        $this->update($id, $this->payload([$a, $b], ['latitude' => -7.3]))->assertSessionHasErrors('latitude');
        $this->update($id, $this->payload([$a, $b], ['longitude' => 112.8]))->assertSessionHasErrors('latitude');
        $this->update($id, $this->payload([$a, $b], ['radius_m' => 200]))->assertSessionHasErrors('latitude');
        $this->update($id, $this->payload([$a, $b], ['start_at' => $this->local(1, '09:00')]))->assertSessionHasErrors('latitude');
        $this->update($id, $this->payload([$a, $b], ['end_at' => $this->local(1, '18:00')]))->assertSessionHasErrors('latitude');
        $this->assertDatabaseHas('assignments', ['id' => $id, 'radius_m' => 100]);

        // Sales yang sudah absen tidak bisa dikeluarkan, sales lain boleh
        $this->update($id, $this->payload([$b]))->assertSessionHasErrors('employee_ids');
        $this->assertSame([$a, $b], $this->pivotIds($id));

        // Judul, deskripsi, alamat, dan sales tambahan tetap boleh diubah
        $c = $this->sales('K003');
        $this->update($id, $this->payload([$a, $c], ['title' => 'Judul Baru', 'address' => 'Alamat Baru']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assignments', ['id' => $id, 'title' => 'Judul Baru', 'address' => 'Alamat Baru']);
        $this->assertSame([$a, $c], $this->pivotIds($id));
        $this->assertSame('tiba', DB::table('assignment_employees')->where('assignment_id', $id)->where('employee_id', $a)->value('status'));
    }

    public function test_time_can_be_changed_before_anyone_attends_but_not_into_the_past(): void
    {
        $a = $this->sales('K001');
        $this->store($this->payload([$a]))->assertSessionHasNoErrors();
        $id = (int) DB::table('assignments')->value('id');

        $this->update($id, $this->payload([$a], ['start_at' => $this->local(2, '09:00'), 'end_at' => $this->local(2, '18:00')]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('02:00', Carbon::parse(DB::table('assignments')->value('start_at'))->utc()->format('H:i'));

        $this->update($id, $this->payload([$a], ['start_at' => $this->local(-1, '09:00'), 'end_at' => $this->local(2, '18:00')]))
            ->assertSessionHasErrors('start_at');
    }

    public function test_cancelled_ended_and_completed_assignments_cannot_be_changed(): void
    {
        $a = $this->sales('K001');
        $cancelled = $this->insertAssignment(['status' => 'dibatalkan'], [$a]);
        $completed = $this->insertAssignment(['status' => 'selesai'], [$a]);
        $ended = $this->insertAssignment([
            'start_at' => Carbon::now('UTC')->subDays(2)->format('c'),
            'end_at' => Carbon::now('UTC')->subDays(2)->addHours(8)->format('c'),
        ], [$a]);

        foreach ([$cancelled, $completed, $ended] as $id) {
            $this->update($id, $this->payload([$a], ['title' => 'Ubah']))->assertSessionHasErrors('assignment');
            $this->actingAs($this->owner)->patch(route('assignments.cancel', $id), ['reason' => 'Coba batalkan'])->assertSessionHasErrors('assignment');
            $this->assertDatabaseMissing('assignments', ['id' => $id, 'title' => 'Ubah']);
        }

        $this->assertDatabaseHas('assignments', ['id' => $ended, 'status' => 'ditugaskan']);
    }

    public function test_owner_can_cancel_with_reason_and_it_is_audited(): void
    {
        $a = $this->sales('K001');
        $id = $this->insertAssignment([], [$a]);
        $cancel = fn (array $body) => $this->actingAs($this->owner)->patch(route('assignments.cancel', $id), $body);

        $cancel([])->assertSessionHasErrors('reason');
        $cancel(['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('assignments', ['id' => $id, 'status' => 'ditugaskan']);

        $cancel(['reason' => 'Klien membatalkan kunjungan'])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Penugasan berhasil dibatalkan.');

        $this->assertDatabaseHas('assignments', ['id' => $id, 'status' => 'dibatalkan']);
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'Assignment', 'entity_id' => $id, 'action' => 'batalkan', 'reason' => 'Klien membatalkan kunjungan',
        ]);
        $this->assertSame([$a], $this->pivotIds($id)); // daftar sales tetap utuh

        $cancel(['reason' => 'Sekali lagi'])->assertSessionHasErrors('assignment'); // sudah dibatalkan
    }

    public function test_running_assignment_with_attendance_can_still_be_cancelled(): void
    {
        $a = $this->sales('K001');
        $id = $this->insertAssignment([
            'status' => 'berjalan',
            'start_at' => Carbon::now('UTC')->subHour()->format('c'),
            'end_at' => Carbon::now('UTC')->addHours(5)->format('c'),
        ], [$a]);
        DB::table('assignment_employees')->where('assignment_id', $id)->update(['status' => 'tiba', 'arrived_at' => now()]);

        $this->actingAs($this->owner)->patch(route('assignments.cancel', $id), ['reason' => 'Dibatalkan pusat'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assignments', ['id' => $id, 'status' => 'dibatalkan']);
        $this->assertSame('tiba', DB::table('assignment_employees')->where('assignment_id', $id)->value('status')); // bukti tetap ada
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $a = $this->sales('K001');
        $id = $this->insertAssignment([], [$a]);
        $employeeUser = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($employeeUser)->get(route('assignments.index'))->assertForbidden();
        $this->actingAs($employeeUser)->post(route('assignments.store'), $this->payload([$a]))->assertForbidden();
        $this->actingAs($employeeUser)->put(route('assignments.update', $id), $this->payload([$a]))->assertForbidden();
        $this->actingAs($employeeUser)->patch(route('assignments.cancel', $id), ['reason' => 'X'])->assertForbidden();
        $this->assertDatabaseCount('assignments', 1);
        $this->assertDatabaseHas('assignments', ['id' => $id, 'status' => 'ditugaskan']);

        auth()->logout();
        $this->get(route('assignments.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_assignment(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->sales('K001', true, $other, $otherOwner);
        $id = $this->insertAssignment(['title' => 'Milik B'], [$foreign], $other, $otherOwner);
        $mine = $this->sales('K002');

        $this->update($id, $this->payload([$mine], ['title' => 'Dibajak']))->assertNotFound();
        $this->actingAs($this->owner)->patch(route('assignments.cancel', $id), ['reason' => 'Dibajak'])->assertNotFound();

        $this->assertDatabaseHas('assignments', ['id' => $id, 'title' => 'Milik B', 'status' => 'ditugaskan']);
    }

    public function test_index_lists_only_own_company_with_phases_filters_and_options(): void
    {
        $a = $this->sales('K001');
        $b = $this->sales('K002');
        $this->sales('K003', active: false);
        $this->insertEmployee($this->company, $this->owner, 'K010', active: true); // staf kantor: bukan pilihan sales

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertAssignment(['title' => 'Milik B'], [$this->sales('K001', true, $other, $otherOwner)], $other, $otherOwner);

        $now = Carbon::now('UTC');
        $at = fn (Carbon $from, int $hours) => ['start_at' => $from->format('c'), 'end_at' => $from->copy()->addHours($hours)->format('c')];

        $this->insertAssignment(['title' => 'Akan Datang'] + $at($now->copy()->addDays(3), 8), [$a]);
        $running = $this->insertAssignment(['title' => 'Sedang Berjalan', 'status' => 'berjalan'] + $at($now->copy()->subHour(), 6), [$a, $b]);
        $this->insertAssignment(['title' => 'Sudah Berakhir'] + $at($now->copy()->subDays(2), 8), [$b]);
        $this->insertAssignment(['title' => 'Dibatalkan', 'status' => 'dibatalkan'] + $at($now->copy()->addDay(), 8), [$a]);
        $this->insertAssignment(['title' => 'Selesai', 'status' => 'selesai'] + $at($now->copy()->subDays(5), 8), [$a]);
        DB::table('assignment_employees')->where('assignment_id', $running)->where('employee_id', $a)->update(['status' => 'tiba', 'arrived_at' => now()]);

        $this->actingAs($this->owner)->get(route('assignments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('assignments/index', false)
                ->has('assignments.data', 5) // milik perusahaan lain tidak ikut
                ->missing('assignments.data.0.company_id')
                ->has('salesOptions', 2)
                ->where('salesOptions.0.employee_code', 'K001')
                ->where('salesOptions.0.category', 'sales_lapangan')
                ->missing('salesOptions.0.company_id')
                ->where('defaults.radius_m', 50)
                ->where('defaults.max_span_days', 31)
                ->has('defaults.now_local'));

        $byPhase = [
            'akan_datang' => ['Akan Datang'],
            'berjalan' => ['Sedang Berjalan'],
            'berakhir' => ['Selesai', 'Sudah Berakhir'],
            'dibatalkan' => ['Dibatalkan'],
        ];

        foreach ($byPhase as $phase => $titles) {
            $response = $this->actingAs($this->owner)->get(route('assignments.index', ['status' => $phase]));
            $found = collect($response->viewData('page')['props']['assignments']['data'])->pluck('title')->sort()->values()->all();

            $this->assertSame(collect($titles)->sort()->values()->all(), $found, "Fase {$phase}");
        }

        $this->actingAs($this->owner)->get(route('assignments.index', ['status' => 'berjalan']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('assignments/index', false)
                ->where('assignments.data.0.phase', 'berjalan')
                ->where('assignments.data.0.is_locked', true)
                ->where('assignments.data.0.can_edit', true)
                ->where('assignments.data.0.counts.total', 2)
                ->where('assignments.data.0.counts.arrived', 1)
                ->where('assignments.data.0.counts.assigned', 1)
                ->where('assignments.data.0.employees.0.employee_code', 'K001')
                ->where('assignments.data.0.employees.0.status', 'tiba')
                ->missing('assignments.data.0.employees.0.face_embedding'));

        $this->actingAs($this->owner)->get(route('assignments.index', ['status' => 'dibatalkan']))
            ->assertInertia(fn (Assert $page) => $page->component('assignments/index', false)->where('assignments.data.0.can_cancel', false));

        $this->actingAs($this->owner)->get(route('assignments.index', ['search' => 'K002']))
            ->assertInertia(fn (Assert $page) => $page->component('assignments/index', false)->has('assignments.data', 2));

        $this->actingAs($this->owner)->get(route('assignments.index', ['search' => 'Berakhir']))
            ->assertInertia(fn (Assert $page) => $page->component('assignments/index', false)->has('assignments.data', 1)->where('assignments.data.0.title', 'Sudah Berakhir'));
    }

    public function test_index_times_are_shown_in_company_local_time(): void
    {
        $a = $this->sales('K001');
        $this->store($this->payload([$a], ['start_at' => $this->local(1, '08:00'), 'end_at' => $this->local(1, '17:00')]))->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('assignments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('assignments/index', false)
                ->where('assignments.data.0.start_at', $this->local(1, '08:00'))
                ->where('assignments.data.0.end_at', $this->local(1, '17:00'))
                ->where('assignments.data.0.latitude', -7.257472));
    }

    public function test_attendance_checks_run_on_the_real_tables(): void
    {
        $this->assertTrue(Schema::hasColumns('attendance_logs', ['assignment_id', 'employee_id']));
        $this->assertTrue(Schema::hasColumns('assignment_employees', ['assignment_id', 'employee_id', 'status', 'arrived_at', 'completed_at']));

        $staffing = app(AssignmentStaffing::class);
        $a = $this->sales('K001');
        $id = $this->insertAssignment([], [$a]);

        $this->assertSame([], $staffing->attendedEmployeeIds($id));
        $this->assertFalse($staffing->hasAttendance($id));

        DB::table('assignment_employees')->where('assignment_id', $id)->update([
            'status' => 'selesai',
            'arrived_at' => now(),
            'completed_at' => now(),
        ]);
        $this->assertSame([$a], $staffing->attendedEmployeeIds($id));
        $this->assertTrue($staffing->hasAttendance($id));

        // Status terlewat bukan absensi
        DB::table('assignment_employees')->where('assignment_id', $id)->update([
            'status' => 'terlewat',
            'arrived_at' => null,
            'completed_at' => null,
        ]);
        $this->assertFalse($staffing->hasAttendance($id));

        // DB::table('assignment_employees')->where('assignment_id', $id)->update(['status' => 'selesai']);
        // $this->assertSame([$a], $staffing->attendedEmployeeIds($id));
        // $this->assertTrue($staffing->hasAttendance($id));

        // // Status terlewat bukan absensi
        // DB::table('assignment_employees')->where('assignment_id', $id)->update(['status' => 'terlewat']);
        // $this->assertFalse($staffing->hasAttendance($id));
    }
}
