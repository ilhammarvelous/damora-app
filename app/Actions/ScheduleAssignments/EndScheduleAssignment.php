<?php

namespace App\Actions\ScheduleAssignments;

use App\Enums\AuditAction;
use App\Models\ScheduleAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Schedule\AttendanceLock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EndScheduleAssignment
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceLock $lock,
    ) {}

    /**
     * Mengakhiri penerapan pada tanggal tertentu. Tanggal akhir hanya bisa dimajukan, tidak diperpanjang.
     */
    public function execute(User $actor, ScheduleAssignment $assignment, string $endDate): ScheduleAssignment
    {
        $from = $assignment->effective_from->toDateString();
        $oldUntil = $assignment->effective_until?->toDateString();

        if ($endDate < $from) {
            throw ValidationException::withMessages([
                'effective_until' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai ('.$assignment->effective_from->format('d/m/Y').').',
            ]);
        }

        if ($oldUntil !== null && $endDate === $oldUntil) {
            return $assignment;
        }

        if ($oldUntil !== null && $endDate > $oldUntil) {
            throw ValidationException::withMessages([
                'effective_until' => 'Tanggal berakhir hanya bisa dimajukan. Untuk memperpanjang, buat penerapan baru.',
            ]);
        }

        // Tanggal yang terlepas dari penerapan ini: setelah endDate sampai tanggal berakhir lama
        $tailFrom = Carbon::parse($endDate)->addDay()->toDateString();

        if ($this->lock->hasAttendance($assignment->affectedEmployeeIds(), $tailFrom, $oldUntil)) {
            throw ValidationException::withMessages([
                'effective_until' => 'Sudah ada absensi setelah tanggal tersebut, sehingga jadwalnya tidak bisa diubah. Pilih tanggal yang lebih akhir.',
            ]);
        }

        return DB::transaction(function () use ($actor, $assignment, $endDate, $oldUntil) {
            $assignment->forceFill(['effective_until' => $endDate])->save();

            $this->audit->record($actor, AuditAction::UPDATE, $assignment, ['effective_until' => $oldUntil], ['effective_until' => $endDate]);

            return $assignment;
        });
    }
}
