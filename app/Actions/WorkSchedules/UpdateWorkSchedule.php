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
        $wantsDefault = (bool) $data['is_default'];

        // Perusahaan tidak boleh tanpa shift default: default hanya bisa digantikan shift lain
        if ($schedule->is_default && ! $wantsDefault) {
            throw ValidationException::withMessages([
                'is_default' => 'Shift default tidak bisa dimatikan. Jadikan shift lain sebagai default, maka shift ini berhenti menjadi default otomatis.',
            ]);
        }

        if ($wantsDefault && ! $schedule->is_default && ! $schedule->is_active) {
            throw ValidationException::withMessages([
                'is_default' => 'Shift nonaktif tidak bisa dijadikan default. Aktifkan shift ini terlebih dahulu.',
            ]);
        }

        return DB::transaction(function () use ($actor, $schedule, $data, $wantsDefault) {
            $before = $schedule->auditSnapshot();

            $schedule->forceFill(WorkSchedule::attributesFromInput($data));
            if ($schedule->isDirty()) {
                $schedule->save();
            }

            $schedule->syncWorkDays($data['work_days']);

            if ($wantsDefault && ! $schedule->is_default) {
                $schedule->makeDefault();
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
