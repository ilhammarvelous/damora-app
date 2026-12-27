<?php

namespace App\Actions\Overtime;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\FilePurpose;
use App\Enums\OvertimeStatus;
use App\Models\Employee;
use App\Models\OvertimeRecord;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\Leave\LeaveAttachmentPreparer;
use App\Support\CompanyTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreateOvertimeRecord
{
    private const SQLSTATE_EXCLUSION_VIOLATION = '23P01';

    // Lampiran disimpan 12 bulan setelah hari lembur
    public const RETENTION_MONTHS = 12;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveAttachmentPreparer $attachments,
        private readonly FileStorage $files,
    ) {}

    /**
     * Owner mencatat pengajuan lembur atas nama karyawan. Status awal selalu menunggu keputusan.
     * Durasi dihitung dari selisih waktu, tanpa pembulatan.
     *
     * @param  array<string, mixed>  $data  employee_id, starts_at, ends_at (waktu lokal perusahaan), reason
     *
     * @throws ValidationException
     */
    public function execute(User $actor, array $data, ?UploadedFile $attachment): OvertimeRecord
    {
        $companyId = (int) $actor->company_id;
        $timezone = $actor->company->timezone;

        $start = CompanyTime::parse((string) $data['starts_at'], $timezone);
        $end = CompanyTime::parse((string) $data['ends_at'], $timezone);

        if ($start === null || $end === null) {
            throw ValidationException::withMessages([$start === null ? 'starts_at' : 'ends_at' => 'Waktu lembur tidak valid.']);
        }

        if ($end <= $start) {
            throw ValidationException::withMessages(['ends_at' => 'Waktu selesai harus setelah waktu mulai.']);
        }

        $minutes = (int) $start->diffInMinutes($end);

        if ($minutes > OvertimeRecord::MAX_MINUTES) {
            throw ValidationException::withMessages(['ends_at' => 'Durasi lembur maksimal 24 jam.']);
        }

        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employee = Employee::listing()->where('employees.company_id', $companyId)->where('employees.id', (int) $data['employee_id'])->first();

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan tidak ditemukan.']);
        }

        if ($employee->status !== AccountStatus::ACTIVE) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan nonaktif tidak bisa diberi lembur.']);
        }

        if ($start->toDateString() < $employee->start_date->toDateString()) {
            throw ValidationException::withMessages(['starts_at' => 'Lembur tidak bisa dicatat sebelum tanggal bergabung karyawan.']);
        }

        if ($employee->end_date !== null && $start->toDateString() > $employee->end_date->toDateString()) {
            throw ValidationException::withMessages(['starts_at' => 'Lembur tidak bisa dicatat setelah karyawan berhenti.']);
        }

        // Pekerjaan berat memproses lampiran dilakukan sebelum transaksi dibuka
        $prepared = $attachment === null ? null : $this->attachments->prepare($attachment);
        $storedKey = null;

        try {
            return DB::transaction(function () use (&$storedKey, $actor, $companyId, $timezone, $employee, $start, $end, $minutes, $data, $prepared) {
                // Dua pengajuan serentak untuk karyawan yang sama tidak boleh saling menimpa
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();

                $startUtc = $start->utc();
                $endUtc = $end->utc();

                $overlap = OvertimeRecord::query()
                    ->where('company_id', $companyId)
                    ->where('employee_id', $employee->id)
                    ->whereIn('status', [OvertimeStatus::PENDING->value, OvertimeStatus::APPROVED->value])
                    ->overlapping($startUtc, $endUtc)
                    ->first();

                if ($overlap !== null) {
                    throw ValidationException::withMessages([
                        'starts_at' => sprintf(
                            'Bertumpuk dengan lembur %s sampai %s yang masih menunggu atau disetujui.',
                            $overlap->starts_at->toImmutable()->setTimezone($timezone)->format('d/m/Y H:i'),
                            $overlap->ends_at->toImmutable()->setTimezone($timezone)->format('d/m/Y H:i'),
                        ),
                    ]);
                }

                $file = null;
                if ($prepared !== null) {
                    $file = $this->files->storeDocument(
                        $actor,
                        FilePurpose::OVERTIME_ATTACHMENT,
                        $prepared->binary,
                        $prepared->mime,
                        $prepared->originalName,
                        $end->addMonths(self::RETENTION_MONTHS),
                    );
                    $storedKey = $file->storage_key;
                }

                $record = new OvertimeRecord();
                $record->fill(['reason' => trim((string) $data['reason'])]);
                $record->forceFill([
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'employee_id' => $employee->id,
                    'starts_at' => $startUtc,
                    'ends_at' => $endUtc,
                    'duration_minutes' => $minutes,
                    'attachment_file_id' => $file?->id,
                    'attendance_day_id' => $data['attendance_day_id'] ?? null, // hanya dari kode, tidak dari input pengguna
                    'status' => OvertimeStatus::PENDING,
                    'requested_by' => $actor->id,
                ])->save();

                $this->audit->record($actor, AuditAction::CREATE, $record, new: $record->auditSnapshot());

                return $record;
            });
        } catch (QueryException $e) {
            $this->files->deleteQuietly($storedKey);

            // Pengaman terakhir bila dua permintaan lolos pemeriksaan bersamaan
            if ($e->getCode() === self::SQLSTATE_EXCLUSION_VIOLATION) {
                throw ValidationException::withMessages(['starts_at' => 'Waktu lembur bertumpuk dengan lembur lain milik karyawan ini.']);
            }

            throw $e;
        } catch (Throwable $e) {
            // Transaksi sudah dibatalkan; berkas fisiknya perlu dibersihkan sendiri
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }
    }
}
