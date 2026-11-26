<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateWorkSchedule
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, WorkSchedule $schedule, array $data): WorkSchedule
    {
        if ($data['is_default'] && ! $schedule->is_default && ! $schedule->is_active) {
            throw ValidationException::withMessages([
                'is_default' => 'Shift nonaktif tidak bisa dijadikan default. Aktifkan shift ini terlebih dahulu.',
            ]);
        }

        return DB::transaction(function () use ($actor, $schedule, $data) {
            $before = $schedule->auditSnapshot();

            $schedule->forceFill(WorkSchedule::attributesFromInput($data));
            if ($schedule->isDirty()) {
                $schedule->save();
            }

            $schedule->syncWorkDays($data['work_days']);

            if ($data['is_default'] && ! $schedule->is_default) {
                $schedule->makeDefault();
            } elseif (! $data['is_default'] && $schedule->is_default) {
                $schedule->forceFill(['is_default' => false])->save();
            }

            $after = $schedule->auditSnapshot();
            $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

            // Tidak ada yang berubah: tidak perlu mencatat audit
            if ($changed === []) {
                return $schedule;
            }

            $this->audit->record($actor, AuditAction::UPDATE, $schedule, Arr::only($before, $changed), Arr::only($after, $changed));

            return $schedule;
        });
    }
}
