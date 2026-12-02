<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\FilePurpose;
use App\Enums\LeaveRequestStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\Leave\LeaveAttachmentPreparer;
use App\Services\Leave\LeaveAttendanceMarker;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\Leave\LeaveQuota;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreateLeaveRequest
{
    private const SQLSTATE_EXCLUSION_VIOLATION = '23P01';

    // Lampiran disimpan minimal 12 bulan setelah hari terakhir izin
    public const RETENTION_MONTHS = 12;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveDayCalculator $calculator,
        private readonly LeaveAttendanceMarker $marker,
        private readonly LeaveQuota $quota,
        private readonly LeaveAttachmentPreparer $attachments,
        private readonly FileStorage $files,
    ) {}

    /**
     * Owner mencatat atas nama karyawan (boleh langsung disetujui), atau karyawan mengajukan untuk dirinya
     * sendiri (selalu menunggu keputusan owner).
     *
     * @param  array<string, mixed>  $data  start_date, end_date, leave_type_id, reason
     * @return array{leave: LeaveRequest, approved: bool, warning: string}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(User $actor, Employee $employee, array $data, ?UploadedFile $attachment, bool $approveNow): array
    {
        $this->authorizeActor($actor, $employee, $approveNow);

        $companyId = (int) $actor->company_id;
        $from = (string) $data['start_date'];
        $to = (string) $data['end_date'];

        $type = LeaveType::query()->where('company_id', $companyId)->find((int) $data['leave_type_id']);

        if ($type === null || ! $type->is_active) {
            throw ValidationException::withMessages(['leave_type_id' => 'Jenis izin tidak ditemukan atau tidak aktif.']);
        }

        if ($employee->status !== AccountStatus::ACTIVE) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan nonaktif tidak bisa mengajukan izin.']);
        }

        if ($type->requires_attachment && $attachment === null) {
            throw ValidationException::withMessages(['attachment' => 'Lampiran wajib untuk jenis izin ini.']);
        }

        $days = $this->calculator->workDays($employee, $from, $to);

        if ($days === []) {
            throw ValidationException::withMessages([
                'start_date' => 'Rentang tanggal tidak berisi hari kerja karyawan (hari libur, bukan hari kerja, atau jadwal belum ditetapkan).',
            ]);
        }

        $dates = array_column($days, 'date');

        // Pemeriksaan awal tanpa kunci, sebelum pekerjaan berat memproses lampiran
        $this->marker->assertFree((int) $employee->id, $dates, 'start_date');

        $prepared = $attachment === null ? null : $this->attachments->prepare($attachment);
        $storedKey = null;

        try {
            $result = DB::transaction(function () use (&$storedKey, $actor, $employee, $type, $from, $to, $days, $dates, $data, $prepared, $approveNow, $companyId) {
                // Satu pengajuan pada satu waktu untuk karyawan yang sama
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();

                $overlap = LeaveRequest::query()
                    ->with('leaveType:id,name')
                    ->where('company_id', $companyId)
                    ->where('employee_id', $employee->id)
                    ->whereIn('status', LeaveRequestStatus::activeValues())
                    ->overlapping($from, $to)
                    ->first();

                if ($overlap !== null) {
                    throw ValidationException::withMessages([
                        'start_date' => sprintf(
                            'Bertumpuk dengan pengajuan %s (%s sampai %s) yang masih menunggu atau disetujui. Batalkan pengajuan itu terlebih dahulu.',
                            $overlap->leaveType?->name ?? 'izin',
                            $overlap->start_date->format('d/m/Y'),
                            $overlap->end_date->format('d/m/Y'),
                        ),
                    ]);
                }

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
                $leave->fill(['start_date' => $from, 'end_date' => $to, 'reason' => trim((string) $data['reason'])]);
                $leave->forceFill([
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'employee_id' => $employee->id,
                    'leave_type_id' => $type->id,
                    'total_days' => count($days),
                    'attachment_file_id' => $file?->id,
                    'status' => $approveNow ? LeaveRequestStatus::APPROVED : LeaveRequestStatus::PENDING,
                    'requested_by' => $actor->id,
                    'decided_by' => $approveNow ? $actor->id : null,
                    'decided_at' => $approveNow ? now() : null,
                ])->save();

                $this->audit->record($actor, AuditAction::CREATE, $leave, new: $leave->auditSnapshot());

                $warning = $this->quota->warningFor($type, (int) $employee->id, $dates, $leave->id);

                if ($approveNow) {
                    $this->marker->mark($leave, $days);

                    $this->audit->record(
                        $actor,
                        AuditAction::APPROVE,
                        $leave,
                        ['status' => LeaveRequestStatus::PENDING->value],
                        ['status' => LeaveRequestStatus::APPROVED->value],
                        'Dicatat dan disetujui langsung oleh owner.',
                    );
                }

                return ['leave' => $leave, 'approved' => $approveNow, 'warning' => $warning];
            });
        } catch (QueryException $e) {
            $this->files->deleteQuietly($storedKey);

            // Pengaman terakhir bila dua permintaan lolos pemeriksaan bersamaan
            if ($e->getCode() === self::SQLSTATE_EXCLUSION_VIOLATION) {
                throw ValidationException::withMessages(['start_date' => 'Rentang tanggal bertumpuk dengan pengajuan izin lain.']);
            }

            throw $e;
        } catch (Throwable $e) {
            // Transaksi sudah dibatalkan; berkas fisiknya perlu dibersihkan sendiri
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }

        return $result;
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeActor(User $actor, Employee $employee, bool $approveNow): void
    {
        if ($actor->isOwner()) {
            if ((int) $employee->company_id !== (int) $actor->company_id) {
                throw new AuthorizationException('Karyawan bukan milik perusahaan Anda.');
            }

            return;
        }

        // Karyawan hanya boleh mengajukan untuk dirinya sendiri dan tidak boleh langsung menyetujui
        if ($approveNow || (int) $employee->user_id !== (int) $actor->id) {
            throw new AuthorizationException('Karyawan hanya bisa mengajukan izin untuk dirinya sendiri.');
        }
    }
}
