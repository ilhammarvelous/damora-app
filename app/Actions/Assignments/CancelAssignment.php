<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentStatus;
use App\Enums\AuditAction;
use App\Models\Assignment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CancelAssignment
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Membatalkan penugasan. Absensi yang sudah tercatat tetap utuh sebagai bukti.
     */
    public function execute(User $actor, Assignment $assignment, string $reason): Assignment
    {
        return DB::transaction(function () use ($actor, $assignment, $reason) {
            $assignment = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            if (! $assignment->canBeChanged(now())) {
                throw ValidationException::withMessages([
                    'assignment' => 'Penugasan yang sudah selesai, berakhir, atau dibatalkan tidak bisa dibatalkan.',
                ]);
            }

            $old = $assignment->status->value;

            $assignment->forceFill(['status' => AssignmentStatus::CANCELLED])->save();

            $this->audit->record(
                $actor,
                AuditAction::CANCEL,
                $assignment,
                ['status' => $old],
                ['status' => AssignmentStatus::CANCELLED->value],
                $reason,
            );

            return $assignment;
        });
    }
}
