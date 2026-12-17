<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Enums\WorkScheduleType;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use App\Services\Schedule\WorkScheduleDays;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateWorkSchedule
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkScheduleDays $days,
    ) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): WorkSchedule
    {
        $type = WorkScheduleType::from((string) $data['type']);
        $rows = $this->days->rows($type, $data);

        try {
            return DB::transaction(function () use ($actor, $data, $type, $rows) {
                $schedule = new WorkSchedule();
                $schedule->fill(['name' => $data['name'], 'type' => $type->value]);
                $schedule->forceFill(['company_id' => $actor->company_id, 'is_active' => true])->save(); // selalu dari pengguna yang login

                $this->days->replace($schedule, $rows);

                $this->audit->record($actor, AuditAction::CREATE, $schedule, new: $schedule->auditSnapshot());

                return $schedule;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jam kerja sudah dipakai di perusahaan Anda.']);
        }
    }
}
