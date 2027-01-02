<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AuditAction;
use App\Enums\FilePurpose;
use App\Enums\LeaveEventAction;
use App\Enums\LeaveKind;
use App\Enums\LeaveRequestStatus;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreateLeaveRequest
{
    private const SQLSTATE_EXCLUSION_VIOLATION = '23P01';

    // Lampiran disimpan 12 bulan setelah hari terakhir
    public const RETENTION_MONTHS = 12;

    public const SUBMIT_NOTE = 'Pengajuan Izin/Cuti dibuat';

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
     * Owner membuat pengajuan cuti atau izin atas nama karyawan. Status awal selalu Diajukan; hari izin
     * baru tercatat di kehadiran setelah disetujui. Kelebihan hak atau kuota hanya menghasilkan peringatan.
     *
     * @param  array<string, mixed>  $data  employee_id, leave_type_id (cuti) atau absence_label (izin), start_date, end_date, reason
     * @return array{leave: LeaveRequest, warning: string}
     *
     * @throws ValidationException
     */
    public function execute(User $actor, LeaveKind $kind, array $data, ?UploadedFile $attachment): array
    {
        $companyId = (int) $actor->company_id;
        $from = (string) $data['start_date'];
        $to = (string) $data['end_date'];

        ['type' => $type, 'label' => $label] = $this->rules->typeAndLabel($companyId, $kind, $data);
        $employee = $this->rules->activeEmployee($companyId, (int) $data['employee_id']);
        $days = $this->rules->days($employee, $from, $to);
        $dates = array_column($days, 'date');

        // Pemeriksaan awal tanpa kunci, sebelum pekerjaan berat memproses lampiran
        $this->marker->assertFree((int) $employee->id, $dates, 'start_date');

        $prepared = $attachment === null ? null : $this->attachments->prepare($attachment);
        $storedKey = null;

        try {
            return DB::transaction(function () use (&$storedKey, $actor, $companyId, $kind, $type, $label, $employee, $from, $to, $days, $dates, $data, $prepared) {
                // Satu pengajuan pada satu waktu untuk karyawan yang sama
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();

                $this->rules->assertNoOverlap($companyId, (int) $employee->id, $from, $to);
                $this->marker->assertFree((int) $employee->id, $dates, 'start_date');

                $file = null;
                if ($prepared !== null) {
                    $file = $this->files->storeDocument(
                        $actor,
                        FilePurpose::LEAVE_ATTACHMENT,
                        $prepared->binary,
                        $prepared->mime,
                        $prepared->originalName,
                        Carbon::parse($to)->addMonths(self::RETENTION_MONTHS),
                    );
                    $storedKey = $file->storage_key;
                }

                $leave = new LeaveRequest();
                $leave->fill(['reason' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null]);
                $leave->forceFill([
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'employee_id' => $employee->id,
                    'kind' => $kind,
                    'leave_type_id' => $type?->id,
                    'absence_label' => $label,
                    'start_date' => $from,
                    'end_date' => $to,
                    'total_days' => count($days),
                    'attachment_file_id' => $file?->id,
                    'status' => LeaveRequestStatus::PENDING,
                    'requested_by' => $actor->id,
                ])->save();

                $this->events->record($leave, $actor, LeaveEventAction::SUBMIT, self::SUBMIT_NOTE);
                $this->audit->record($actor, AuditAction::CREATE, $leave, new: $leave->auditSnapshot());

                return ['leave' => $leave, 'warning' => $this->balance->warnings($companyId, (int) $employee->id, $kind, $type, $dates)];
            });
        } catch (QueryException $e) {
            $this->files->deleteQuietly($storedKey);

            // Pengaman terakhir bila dua permintaan lolos pemeriksaan bersamaan
            if ($e->getCode() === self::SQLSTATE_EXCLUSION_VIOLATION) {
                throw ValidationException::withMessages(['start_date' => 'Rentang tanggal bertumpuk dengan pengajuan lain milik karyawan ini.']);
            }

            throw $e;
        } catch (Throwable $e) {
            // Transaksi sudah dibatalkan; berkas fisiknya perlu dibersihkan sendiri
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }
    }
}
