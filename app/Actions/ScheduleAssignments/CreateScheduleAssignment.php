<?php

namespace App\Actions\ScheduleAssignments;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use App\Models\ScheduleAssignment;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use App\Services\Schedule\AttendanceLock;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateScheduleAssignment
{
    private const SQLSTATE_EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceLock $lock,
    ) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): ScheduleAssignment
    {
        $companyId = (int) $actor->company_id;
        $from = (string) $data['effective_from'];
        $until = filled($data['effective_until'] ?? null) ? (string) $data['effective_until'] : null;
        $isEmployee = $data['target_type'] === 'employee';
        $targetId = (int) $data['target_id'];

        $schedule = WorkSchedule::query()->where('company_id', $companyId)->find((int) $data['schedule_id']);
        if ($schedule === null || ! $schedule->is_active) {
            throw ValidationException::withMessages(['schedule_id' => 'Shift tidak ditemukan atau tidak aktif.']);
        }

        if ($isEmployee) {
            $employee = Employee::listing()->where('company_id', $companyId)->find($targetId);

            if ($employee === null) {
                throw ValidationException::withMessages(['target_id' => 'Karyawan tidak ditemukan.']);
            }

            if ($employee->status !== AccountStatus::ACTIVE) {
                throw ValidationException::withMessages(['target_id' => 'Karyawan nonaktif tidak bisa diberi shift.']);
            }

            $column = 'employee_id';
            $table = 'employees';
            $affected = [$targetId];
        } else {
            $group = EmployeeGroup::query()->where('company_id', $companyId)->find($targetId);

            if ($group === null) {
                throw ValidationException::withMessages(['target_id' => 'Kelompok tidak ditemukan.']);
            }

            $column = 'group_id';
            $table = 'employee_groups';
            $affected = DB::table('employee_group_members')->where('group_id', $targetId)->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
        }

        try {
            return DB::transaction(function () use ($actor, $companyId, $schedule, $column, $table, $targetId, $affected, $from, $until) {
                // Kunci baris sasaran agar dua permintaan bersamaan tidak saling menimpa
                DB::table($table)->where('id', $targetId)->lockForUpdate()->first();

                $conflicts = ScheduleAssignment::withoutGlobalScope(CompanyScope::class)
                    ->with('schedule:id,name')
                    ->where('company_id', $companyId)
                    ->where($column, $targetId)
                    ->overlapping($from, $until)
                    ->orderBy('effective_from')
                    ->get();

                // Hanya penerapan terbuka (tanpa tanggal akhir) yang mulai lebih awal boleh ditutup otomatis,
                // dan hanya bila penerapan baru juga terbuka. Selain itu dianggap bertumpuk dan ditolak.
                foreach ($conflicts as $conflict) {
                    $truncatable = $until === null && $conflict->effective_from->toDateString() < $from;

                    if (! $truncatable) {
                        throw ValidationException::withMessages(['effective_from' => $this->conflictMessage($conflict)]);
                    }
                }

                // Keputusan E: tanggal yang sudah punya absensi tidak boleh diubah jadwalnya
                if ($this->lock->hasAttendance($affected, $from, $until)) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'Sudah ada absensi pada rentang tanggal ini, sehingga jadwalnya tidak bisa diubah. Mulai dari tanggal yang belum punya absensi.',
                    ]);
                }

                // Tutup penerapan lama lebih dulu: basis data menolak rentang yang bertumpuk
                $closeOn = Carbon::parse($from)->subDay()->toDateString();

                foreach ($conflicts as $conflict) {
                    $oldUntil = $conflict->effective_until?->toDateString();

                    $conflict->forceFill(['effective_until' => $closeOn])->save();

                    $this->audit->record(
                        $actor,
                        AuditAction::UPDATE,
                        $conflict,
                        ['effective_until' => $oldUntil],
                        ['effective_until' => $closeOn],
                        'Diakhiri otomatis oleh penerapan shift baru.',
                    );
                }

                $assignment = new ScheduleAssignment();
                $assignment->fill(['effective_from' => $from, 'effective_until' => $until]);
                $assignment->forceFill([
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'schedule_id' => $schedule->id,
                    $column => $targetId,
                ])->save();

                $this->audit->record($actor, AuditAction::CREATE, $assignment, new: $assignment->auditSnapshot());

                return $assignment;
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila dua permintaan lolos pemeriksaan bersamaan
            if ($e->getCode() === self::SQLSTATE_EXCLUSION_VIOLATION) {
                throw ValidationException::withMessages(['effective_from' => 'Rentang tanggal bertumpuk dengan penerapan shift lain.']);
            }

            throw $e;
        }
    }

    private function conflictMessage(ScheduleAssignment $conflict): string
    {
        $from = $conflict->effective_from->format('d/m/Y');
        $until = $conflict->effective_until?->format('d/m/Y') ?? 'seterusnya';
        $name = $conflict->schedule?->name ?? 'shift lain';

        return "Bertumpuk dengan penerapan \"{$name}\" ({$from} sampai {$until}). Akhiri penerapan tersebut terlebih dahulu, atau gunakan roster untuk perubahan sementara.";
    }
}
