<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AuditAction;
use App\Enums\FilePurpose;
use App\Enums\LeaveEventAction;
use App\Enums\LeaveKind;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\Leave\LeaveAttachmentPreparer;
use App\Services\Leave\LeaveAttendanceMarker;
use App\Services\Leave\LeaveBalance;
use App\Services\Leave\LeaveEvents;
use App\Services\Leave\LeaveRequestRules;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UpdateLeaveRequest
{
    private const SQLSTATE_EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveRequestRules $rules,
        private readonly LeaveAttendanceMarker $marker,
        private readonly LeaveBalance $balance,
        private readonly LeaveEvents $events,
        private readonly LeaveAttachmentPreparer $attachments,
        private readonly FileStorage $files,
    ) {}

    /**
     * Mengubah pengajuan yang masih Diajukan: jenis, tanggal, catatan, dan lampiran.
     * Karyawan dan jenis pengajuan (cuti atau izin) tidak berubah.
     *
     * @param  array<string, mixed>  $data  leave_type_id (cuti) atau absence_label (izin), start_date, end_date, reason
     * @return array{leave: LeaveRequest, warning: string}
     *
     * @throws ValidationException
     */
    public function execute(User $actor, LeaveRequest $leave, array $data, ?UploadedFile $attachment, bool $removeAttachment): array
    {
        $companyId = (int) $actor->company_id;
        $from = (string) $data['start_date'];
        $to = (string) $data['end_date'];

        ['type' => $type, 'label' => $label] = $this->rules->typeAndLabel($companyId, $leave->kind, $data);
        $employee = Employee::listing()->where('employees.id', $leave->employee_id)->firstOrFail();
        $days = $this->rules->days($employee, $from, $to);
        $dates = array_column($days, 'date');

        $this->marker->assertFree((int) $employee->id, $dates, 'start_date');

        $prepared = $attachment === null ? null : $this->attachments->prepare($attachment);
        $storedKey = null;
        $oldKey = null;

        try {
            $result = DB::transaction(function () use (&$storedKey, &$oldKey, $actor, $leave, $companyId, $type, $label, $employee, $from, $to, $days, $dates, $data, $prepared, $removeAttachment) {
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();
                $locked = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();

                if (!$locked->isPending()) {
                    throw ValidationException::withMessages(['leave_request' => 'Hanya pengajuan yang masih diajukan yang bisa diubah.']);
                }

                $this->rules->assertNoOverlap($companyId, (int) $employee->id, $from, $to, $locked->id);
                $this->marker->assertFree((int) $employee->id, $dates, 'start_date');

                $before = $locked->auditSnapshot();
                $oldFile = $locked->attachment;
                $fileId = $locked->attachment_file_id;

                if ($prepared !== null) {
                    $file = $this->files->storeDocument(
                        $actor,
                        FilePurpose::LEAVE_ATTACHMENT,
                        $prepared->binary,
                        $prepared->mime,
                        $prepared->originalName,
                        Carbon::parse($to)->addMonths(CreateLeaveRequest::RETENTION_MONTHS),
                    );
                    $storedKey = $file->storage_key;
                    $fileId = $file->id;
                } elseif ($removeAttachment) {
                    $fileId = null;
                }

                $locked->fill(['reason' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null]);
                $locked->forceFill([
                    'leave_type_id' => $type?->id,
                    'absence_label' => $label,
                    'start_date' => $from,
                    'end_date' => $to,
                    'total_days' => count($days),
                    'attachment_file_id' => $fileId,
                ])->save();

                // Berkas lama dihapus setelah baris tidak lagi merujuknya
                if ($oldFile !== null && $oldFile->id !== $fileId) {
                    $oldKey = $oldFile->storage_key;
                    $oldFile->delete();
                }

                $after = $locked->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                // Tidak ada yang berubah: tidak perlu mencatat riwayat dan audit
                if ($changed !== []) {
                    $this->events->record($locked, $actor, LeaveEventAction::UPDATED, 'Pengajuan diubah');
                    $this->audit->record($actor, AuditAction::UPDATE, $locked, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return ['leave' => $locked, 'warning' => $this->balance->warnings($companyId, (int) $employee->id, $locked->kind, $type, $dates)];
            });
        } catch (QueryException $e) {
            $this->files->deleteQuietly($storedKey);

            if ($e->getCode() === self::SQLSTATE_EXCLUSION_VIOLATION) {
                throw ValidationException::withMessages(['start_date' => 'Rentang tanggal bertumpuk dengan pengajuan lain milik karyawan ini.']);
            }

            throw $e;
        } catch (Throwable $e) {
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }

        $this->files->deleteQuietly($oldKey);

        return $result;
    }
}
