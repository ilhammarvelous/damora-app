<?php

namespace App\Actions\ShiftSubmissions;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\ShiftSubmissionStatus;
use App\Models\ShiftSubmission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Schedule\ShiftEntryGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DecideShiftSubmission
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ShiftEntryGuard $guard,
    ) {}

    /**
     * Menyetujui: seluruh isi pengajuan menjadi jadwal yang berlaku (menimpa jadwal tanggal yang sama).
     *
     * @throws ValidationException
     */
    public function approve(User $actor, ShiftSubmission $submission, ?string $note): ShiftSubmission
    {
        return $this->decide($actor, $submission, ShiftSubmissionStatus::APPROVED, $note);
    }

    /** @throws ValidationException */
    public function reject(User $actor, ShiftSubmission $submission, string $note): ShiftSubmission
    {
        return $this->decide($actor, $submission, ShiftSubmissionStatus::REJECTED, $note);
    }

    private function decide(User $actor, ShiftSubmission $submission, ShiftSubmissionStatus $decision, ?string $note): ShiftSubmission
    {
        return DB::transaction(function () use ($actor, $submission, $decision, $note) {
            DB::table('shift_submissions')->where('id', $submission->id)->lockForUpdate()->first();
            $submission->refresh();

            if (! $submission->isPending()) {
                throw ValidationException::withMessages(['submission' => 'Pengajuan ini sudah diputuskan.']);
            }

            if ($decision === ShiftSubmissionStatus::APPROVED) {
                $this->apply($actor, $submission);
            }

            $submission->forceFill([
                'status' => $decision,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => filled($note) ? trim((string) $note) : null,
            ])->save();

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $submission,
                ['status' => ShiftSubmissionStatus::PENDING->value],
                ['status' => $decision->value],
                $decision === ShiftSubmissionStatus::APPROVED ? 'Pengajuan jadwal shift disetujui.' : 'Pengajuan jadwal shift ditolak.',
            );

            return $submission;
        });
    }

    private function apply(User $actor, ShiftSubmission $submission): void
    {
        $companyId = (int) $submission->company_id;
        $entries = DB::table('shift_submission_entries')->where('shift_submission_id', $submission->id)->get();
        $ids = $entries->pluck('employee_id')->map(fn ($id) => (int) $id)->unique()->values();

        // Kunci baris karyawan, lalu pastikan semuanya masih aktif
        $statuses = DB::table('employees')->whereIn('id', $ids->all())->orderBy('id')->lockForUpdate()->pluck('status', 'id');
        if ($statuses->contains(fn ($status) => $status !== AccountStatus::ACTIVE->value)) {
            throw ValidationException::withMessages([
                'submission' => 'Ada karyawan di pengajuan ini yang sudah nonaktif. Tolak pengajuan ini lalu ajukan ulang.',
            ]);
        }

        $keys = $entries->map(fn ($e) => $e->employee_id.'|'.substr((string) $e->work_date, 0, 10))->all();

        try {
            $this->guard->assertNoneLocked($companyId, $keys, 'x');
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'submission' => 'Ada tanggal di pengajuan ini yang sudah punya absensi. Tolak pengajuan ini lalu ajukan ulang.',
            ]);
        }

        $now = now();

        foreach ($entries->chunk(500) as $chunk) {
            DB::table('employee_shifts')->upsert(
                $chunk->map(fn ($e) => [
                    'company_id' => $companyId,
                    'employee_id' => (int) $e->employee_id,
                    'work_date' => substr((string) $e->work_date, 0, 10),
                    'work_schedule_id' => $e->work_schedule_id === null ? null : (int) $e->work_schedule_id,
                    'submission_id' => $submission->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all(),
                ['employee_id', 'work_date'],
                ['work_schedule_id', 'submission_id', 'updated_at'],
            );
        }
    }
}
