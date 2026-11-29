<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CreateWorkSchedule
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): WorkSchedule
    {
        return DB::transaction(function () use ($actor, $data) {
            // Perusahaan tanpa shift default: shift pertama otomatis menjadi default
            $hasDefault = WorkSchedule::query()
                ->where('company_id', $actor->company_id)
                ->where('is_default', true)
                ->exists();

            $schedule = new WorkSchedule();
            $schedule->forceFill(WorkSchedule::attributesFromInput($data));
            $schedule->forceFill([
                'company_id' => $actor->company_id, // selalu dari pengguna yang login
                'is_default' => false,
                'is_active' => true,
            ])->save();

            $schedule->syncWorkDays($data['work_days']);

            if ((bool) $data['is_default'] || ! $hasDefault) {
                $schedule->makeDefault();
            }

            $this->audit->record($actor, AuditAction::CREATE, $schedule, new: $schedule->auditSnapshot());

            return $schedule;
        });
    }
}
