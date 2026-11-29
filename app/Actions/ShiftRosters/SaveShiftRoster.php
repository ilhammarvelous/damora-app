<?php

namespace App\Actions\ShiftRosters;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use App\Services\Schedule\AttendanceLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveShiftRoster
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceLock $lock,
    ) {}

    /**
     * Menyimpan perubahan roster sekaligus: semua berhasil atau tidak ada yang tersimpan.
     *
     * @param  list<array{employee_id: int|string, work_date: string, mode: string, schedule_id?: int|string|null}>  $entries
     * @return array{shift: int, off: int, cleared: int, unchanged: int}
     */
    public function execute(User $actor, array $entries): array
    {
        $companyId = (int) $actor->company_id;

        $entries = array_values(array_map(fn (array $entry) => [
            'employee_id' => (int) $entry['employee_id'],
            'work_date' => (string) $entry['work_date'],
            'mode' => (string) $entry['mode'],
            'schedule_id' => filled($entry['schedule_id'] ?? null) ? (int) $entry['schedule_id'] : null,
        ], $entries));

        $employeeIds = array_values(array_unique(array_column($entries, 'employee_id')));
        $scheduleIds = array_values(array_unique(array_filter(array_column($entries, 'schedule_id'))));
        $dates = array_column($entries, 'work_date');
        $minDate = min($dates);
        $maxDate = max($dates);

        // Hanya data perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employees = Employee::listing()->where('company_id', $companyId)->whereIn('id', $employeeIds)->get()->keyBy('id');
        $schedules = WorkSchedule::query()->where('company_id', $companyId)->whereIn('id', $scheduleIds)->get()->keyBy('id');

        $existing = [];
        $rows = DB::table('shift_rosters')
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$minDate, $maxDate])
            ->get(['employee_id', 'work_date', 'schedule_id']);

        foreach ($rows as $row) {
            $existing[$row->employee_id.'|'.substr((string) $row->work_date, 0, 10)] = $row->schedule_id === null ? null : (int) $row->schedule_id;
        }

        $locked = $this->lock->lockedMap($employeeIds, $minDate, $maxDate);

        $errors = [];
        $plan = []; // kunci "karyawan|tanggal" => entri yang akan diterapkan
        $unchanged = 0;

        foreach ($entries as $i => $entry) {
            $key = $entry['employee_id'].'|'.$entry['work_date'];
            $employee = $employees->get($entry['employee_id']);

            if ($employee === null) {
                $errors["entries.$i.employee_id"] = 'Karyawan tidak ditemukan.';
                continue;
            }

            // Entri yang tidak mengubah apa pun dilewati
            $exists = array_key_exists($key, $existing);
            $current = $existing[$key] ?? null;
            $isNoop = match ($entry['mode']) {
                'shift' => $exists && $current === $entry['schedule_id'],
                'off' => $exists && $current === null,
                default => ! $exists,
            };

            if ($isNoop) {
                $unchanged++;
                continue;
            }

            if ($entry['mode'] === 'shift') {
                $schedule = $schedules->get($entry['schedule_id']);

                if ($schedule === null || ! $schedule->is_active) {
                    $errors["entries.$i.schedule_id"] = 'Shift tidak ditemukan atau tidak aktif.';
                    continue;
                }
            }

            if ($employee->status !== AccountStatus::ACTIVE) {
                $errors["entries.$i.employee_id"] = 'Karyawan nonaktif tidak bisa dijadwalkan.';
                continue;
            }

            $start = $employee->start_date->toDateString();
            $end = $employee->end_date?->toDateString();
            if ($entry['work_date'] < $start || ($end !== null && $entry['work_date'] > $end)) {
                $errors["entries.$i.work_date"] = 'Tanggal berada di luar masa kerja karyawan.';
                continue;
            }

            // Keputusan E: tanggal yang sudah punya absensi tidak boleh diubah jadwalnya
            if (isset($locked[$key])) {
                $errors["entries.$i.work_date"] = 'Sudah ada absensi pada tanggal ini, sehingga jadwalnya tidak bisa diubah.';
                continue;
            }

            $plan[$key] = $entry; // bila ada duplikat, entri terakhir yang dipakai
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $result = [
            'shift' => count(array_filter($plan, fn ($e) => $e['mode'] === 'shift')),
            'off' => count(array_filter($plan, fn ($e) => $e['mode'] === 'off')),
            'cleared' => count(array_filter($plan, fn ($e) => $e['mode'] === 'clear')),
            'unchanged' => $unchanged,
        ];

        if ($plan === []) {
            return $result;
        }

        DB::transaction(function () use ($actor, $companyId, $plan, $result) {
            $now = now();

            $upserts = [];
            $deletes = [];

            foreach ($plan as $entry) {
                if ($entry['mode'] === 'clear') {
                    $deletes[$entry['employee_id']][] = $entry['work_date'];
                    continue;
                }

                $upserts[] = [
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'employee_id' => $entry['employee_id'],
                    'work_date' => $entry['work_date'],
                    'schedule_id' => $entry['mode'] === 'shift' ? $entry['schedule_id'] : null, // kosong = libur
                    'created_by' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($upserts !== []) {
                DB::table('shift_rosters')->upsert($upserts, ['employee_id', 'work_date'], ['schedule_id', 'created_by', 'updated_at']);
            }

            foreach ($deletes as $employeeId => $employeeDates) {
                DB::table('shift_rosters')
                    ->where('company_id', $companyId)
                    ->where('employee_id', $employeeId)
                    ->whereIn('work_date', $employeeDates)
                    ->delete();
            }

            $changedDates = array_column($plan, 'work_date');

            // Satu catatan ringkasan per penyimpanan; entity_id berisi id perusahaan
            $this->audit->recordFor(
                $actor,
                AuditAction::UPDATE,
                'ShiftRoster',
                $companyId,
                new: [
                    'from' => min($changedDates),
                    'to' => max($changedDates),
                    'set_shift' => $result['shift'],
                    'set_off' => $result['off'],
                    'cleared' => $result['cleared'],
                    'employee_ids' => array_values(array_unique(array_column($plan, 'employee_id'))),
                ],
                reason: 'Perubahan roster.',
                companyId: $companyId,
            );
        });

        return $result;
    }
}
