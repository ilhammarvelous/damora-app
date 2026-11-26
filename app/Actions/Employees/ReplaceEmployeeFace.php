<?php

namespace App\Actions\Employees;

use App\Enums\AuditAction;
use App\Enums\FilePurpose;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Face\FacePhotoPreparer;
use App\Services\FileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ReplaceEmployeeFace
{
    public function __construct(
        private readonly FacePhotoPreparer $face,
        private readonly FileStorage $files,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Mengganti foto wajah referensi. Foto lama tidak dihapus: ia dijadwalkan terhapus
     * sesuai masa retensi (riwayat absensi masih merujuknya sebagai bukti).
     */
    public function execute(User $actor, Employee $employee, UploadedFile $photo): Employee
    {
        $prepared = $this->face->prepare($photo);
        $storedKey = null;

        try {
            return DB::transaction(function () use (&$storedKey, $actor, $employee, $photo, $prepared) {
                $oldFileId = $employee->face_photo_file_id;
                $oldModel = $employee->face_model_version;

                $file = $this->files->storeImage(
                    $actor,
                    FilePurpose::FACE_REFERENCE,
                    $prepared->binary,
                    $photo->getClientOriginalName(),
                );
                $storedKey = $file->storage_key;

                $employee->enrollFace($file, $prepared->embedding->vector, $prepared->embedding->modelVersion, $actor);

                $this->audit->record(
                    $actor,
                    $oldFileId === null ? AuditAction::FACE_ENROLLED : AuditAction::FACE_REPLACED,
                    $employee,
                    old: ['face_photo_file_id' => $oldFileId, 'face_model_version' => $oldModel],
                    new: ['face_photo_file_id' => $file->id, 'face_model_version' => $prepared->embedding->modelVersion],
                );

                return $employee;
            });
        } catch (Throwable $e) {
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }
    }
}
