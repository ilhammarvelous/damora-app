<?php

namespace App\Actions\Overtime;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\OvertimeStatus;
use App\Models\OvertimeRecord;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DecideOvertimeRecord
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws ValidationException */
    public function approve(User $actor, OvertimeRecord $record, ?string $note): OvertimeRecord
    {
        return $this->decide($actor, $record, OvertimeStatus::APPROVED, $note);
    }

    /** @throws ValidationException */
    public function reject(User $actor, OvertimeRecord $record, string $note): OvertimeRecord
    {
        return $this->decide($actor, $record, OvertimeStatus::REJECTED, $note);
    }

    private function decide(User $actor, OvertimeRecord $record, OvertimeStatus $decision, ?string $note): OvertimeRecord
    {
        $note = filled($note) ? trim((string) $note) : null;

        return DB::transaction(function () use ($actor, $record, $decision, $note) {
            // Kunci baris agar dua keputusan bersamaan tidak saling menimpa
            $locked = OvertimeRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['overtime' => 'Pengajuan ini sudah diputuskan.']);
            }

            if ($decision === OvertimeStatus::APPROVED) {
                $status = DB::table('employees')->where('id', $locked->employee_id)->value('status');

                if ($status !== AccountStatus::ACTIVE->value) {
                    throw ValidationException::withMessages(['overtime' => 'Karyawan sudah nonaktif. Tolak pengajuan ini bila tidak berlaku lagi.']);
                }
            }

            $locked->forceFill([
                'status' => $decision,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();

            $this->audit->record(
                $actor,
                $decision === OvertimeStatus::APPROVED ? AuditAction::APPROVE : AuditAction::REJECT,
                $locked,
                ['status' => OvertimeStatus::PENDING->value],
                ['status' => $decision->value],
                $note,
            );

            return $locked;
        });
    }
}
