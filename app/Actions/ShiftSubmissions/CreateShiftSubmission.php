<?php

namespace App\Actions\ShiftSubmissions;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\ShiftSubmissionStatus;
use App\Models\Employee;
use App\Models\Location;
use App\Models\ShiftSubmission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Schedule\ShiftEntryGuard;
use App\Support\CompanyTime;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateShiftSubmission
{
    public const MAX_DAYS = 31;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ShiftEntryGuard $guard,
    ) {}

    /**
     * Mengajukan jadwal shift beberapa karyawan di satu kantor. Sel yang tidak dikirim berarti tidak diubah.
     * work_schedule_id kosong berarti libur. Semua sel valid atau tidak ada yang tersimpan.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     *
     * @throws ValidationException
     */
    public function execute(User $actor, array $data): ShiftSubmission
    {
        $companyId = (int) $actor->company_id;
        $today = CompanyTime::today($actor->company->timezone);
        $start = (string) $data['start_date'];
        $end = (string) $data['end_date'];

        $entries = collect($data['entries'])->map(fn (array $entry) => [
            'employee_id' => (int) $entry['employee_id'],
            'work_date' => (string) $entry['work_date'],
            'work_schedule_id' => blank($entry['work_schedule_id'] ?? null) ? null : (int) $entry['work_schedule_id'],
        ])->values();

        $this->assertEntries($entries, $start, $end, $today);

        $location = Location::query()->where('company_id', $companyId)->find((int) $data['location_id']);
        if ($location === null || ! $location->is_active) {
            throw ValidationException::withMessages(['location_id' => 'Kantor tidak ditemukan atau tidak aktif.']);
        }

        $ids = $entries->pluck('employee_id')->unique()->values();
        $this->assertEmployees($companyId, $location, $ids);
        $this->assertSchedules($companyId, $entries);

        $keys = $entries->map(fn (array $e) => $e['employee_id'].'|'.$e['work_date'])->all();
        $dates = $entries->pluck('work_date')->unique()->values()->all();

        return DB::transaction(function () use ($actor, $companyId, $location, $start, $end, $entries, $ids, $keys, $dates) {
            // Dua pengajuan serentak untuk karyawan yang sama tidak boleh saling menimpa
            DB::table('employees')->whereIn('id', $ids->all())->orderBy('id')->lockForUpdate()->get(['id']);

            $this->guard->assertNoneLocked($companyId, $keys, 'Ada tanggal yang sudah punya absensi sehingga jadwalnya tidak bisa diubah.');

            $pending = DB::table('shift_submission_entries as e')
                ->join('shift_submissions as s', 's.id', '=', 'e.shift_submission_id')
                ->where('s.company_id', $companyId)
                ->where('s.status', ShiftSubmissionStatus::PENDING->value)
                ->whereIn('e.employee_id', $ids->all())
                ->whereIn('e.work_date', $dates)
                ->get(['e.employee_id', 'e.work_date'])
                ->map(fn ($row) => $row->employee_id.'|'.substr((string) $row->work_date, 0, 10))
                ->all();

            if (array_intersect($pending, $keys) !== []) {
                throw ValidationException::withMessages([
                    'entries' => 'Ada karyawan dan tanggal yang masih menunggu keputusan di pengajuan lain. Putuskan pengajuan itu terlebih dahulu.',
                ]);
            }

            $submission = new ShiftSubmission();
            $submission->forceFill([
                'company_id' => $companyId, // selalu dari pengguna yang login
                'location_id' => $location->id,
                'start_date' => $start,
                'end_date' => $end,
                'manpower' => $ids->count(),
                'status' => ShiftSubmissionStatus::PENDING,
                'submitted_by' => $actor->id,
            ])->save();

            foreach ($entries->chunk(500) as $chunk) {
                DB::table('shift_submission_entries')->insert($chunk->map(fn (array $e) => $e + ['shift_submission_id' => $submission->id])->all());
            }

            $this->audit->record($actor, AuditAction::CREATE, $submission, new: [
                'location_id' => $location->id,
                'start_date' => $start,
                'end_date' => $end,
                'manpower' => $ids->count(),
                'entry_count' => $entries->count(),
            ]);

            return $submission;
        });
    }

    /** @param  Collection<int, array<string, mixed>>  $entries */
    private function assertEntries(Collection $entries, string $start, string $end, string $today): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['entries' => $message]);

        if ((int) Carbon::parse($start)->diffInDays(Carbon::parse($end)) > self::MAX_DAYS - 1) {
            $fail('Periode pengajuan maksimal '.self::MAX_DAYS.' hari.');
        }

        if ($entries->map(fn (array $e) => $e['employee_id'].'|'.$e['work_date'])->duplicates()->isNotEmpty()) {
            $fail('Ada karyawan dan tanggal yang diisi dua kali.');
        }

        foreach ($entries as $entry) {
            if ($entry['work_date'] < $start || $entry['work_date'] > $end) {
                $fail('Ada tanggal di luar periode pengajuan.');
            }

            if ($entry['work_date'] < $today) {
                $fail('Jadwal shift tidak bisa diajukan untuk tanggal yang sudah lewat.');
            }
        }
    }

    /** @param  Collection<int, int>  $ids */
    private function assertEmployees(int $companyId, Location $location, Collection $ids): void
    {
        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employees = Employee::listing()
            ->where('employees.company_id', $companyId)
            ->whereIn('employees.id', $ids->all())
            ->get()
            ->keyBy('id');

        if ($employees->count() !== $ids->count()) {
            throw ValidationException::withMessages(['entries' => 'Ada karyawan yang tidak ditemukan.']);
        }

        $inactive = $employees->filter(fn (Employee $e) => $e->status !== AccountStatus::ACTIVE);
        if ($inactive->isNotEmpty()) {
            throw ValidationException::withMessages(['entries' => 'Karyawan nonaktif tidak bisa dijadwalkan: '.$this->names($inactive).'.']);
        }

        $placed = DB::table('location_employees')->where('location_id', $location->id)->whereIn('employee_id', $ids->all())
            ->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
        $notPlaced = $employees->filter(fn (Employee $e) => ! in_array((int) $e->id, $placed, true));
        if ($notPlaced->isNotEmpty()) {
            throw ValidationException::withMessages(['entries' => 'Belum ditempatkan di kantor ini: '.$this->names($notPlaced).'.']);
        }

        $types = DB::table('work_schedules')
            ->where('company_id', $companyId)
            ->whereIn('id', $employees->pluck('work_schedule_id')->filter()->unique()->all())
            ->pluck('type', 'id');

        $notShift = $employees->filter(fn (Employee $e) => $e->work_schedule_id === null || $types->get((int) $e->work_schedule_id) !== 'shift');
        if ($notShift->isNotEmpty()) {
            throw ValidationException::withMessages(['entries' => 'Karyawan ini belum memakai jam kerja bertipe Shift: '.$this->names($notShift).'.']);
        }
    }

    /** @param  Collection<int, array<string, mixed>>  $entries */
    private function assertSchedules(int $companyId, Collection $entries): void
    {
        $chosen = $entries->pluck('work_schedule_id')->filter()->unique()->values();

        if ($chosen->isEmpty()) {
            return;
        }

        $valid = DB::table('work_schedules')->where('company_id', $companyId)->where('type', 'shift')->where('is_active', true)
            ->whereIn('id', $chosen->all())->count();

        if ($valid !== $chosen->count()) {
            throw ValidationException::withMessages(['entries' => 'Ada jam kerja shift yang tidak ditemukan atau tidak aktif.']);
        }
    }

    /** @param  Collection<int, Employee>  $employees */
    private function names(Collection $employees): string
    {
        return $employees->pluck('full_name')->take(3)->implode(', ');
    }
}
