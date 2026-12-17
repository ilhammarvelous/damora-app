<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use App\Services\Schedule\WorkScheduleDays;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateWorkSchedule
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkScheduleDays $days,
    ) {}

    /**
     * Tipe (Office atau Shift) tidak bisa diubah. Absensi yang sudah tercatat menyimpan salinan jamnya sendiri.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, WorkSchedule $schedule, array $data): WorkSchedule
    {
        $rows = $this->days->rows($schedule->type, $data);

        try {
            return DB::transaction(function () use ($actor, $schedule, $data, $rows) {
                DB::table('work_schedules')->where('id', $schedule->id)->lockForUpdate()->first();

                $before = $schedule->auditSnapshot();

                $schedule->fill(['name' => $data['name']]);
                if ($schedule->isDirty()) {
                    $schedule->save();
                }

                $this->days->replace($schedule, $rows);

                $after = $schedule->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                // Tidak ada yang berubah: tidak perlu mencatat audit
                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $schedule, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $schedule;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jam kerja sudah dipakai di perusahaan Anda.']);
        }
    }
}
