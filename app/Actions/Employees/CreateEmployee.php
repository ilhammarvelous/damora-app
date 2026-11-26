<?php

namespace App\Actions\Employees;

use App\Actions\Employees\Concerns\TranslatesUniqueViolations;
use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\FilePurpose;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmployeeCodeGenerator;
use App\Services\Face\FacePhotoPreparer;
use App\Services\FileStorage;
use App\Support\TemporaryPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class CreateEmployee
{
    use TranslatesUniqueViolations;

    public function __construct(
        private readonly FacePhotoPreparer $face,
        private readonly FileStorage $files,
        private readonly EmployeeCodeGenerator $codes,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Membuat berkas foto, catatan files, akun login, dan data karyawan dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data  hasil validated() tanpa face_photo
     * @return array{employee: Employee, temporary_password: string}
     */
    public function execute(User $actor, array $data, UploadedFile $photo): array
    {
        // Pekerjaan berat dan panggilan layanan luar dilakukan sebelum transaksi dibuka
        $prepared = $this->face->prepare($photo);
        $temporaryPassword = TemporaryPassword::generate();
        $storedKey = null;

        try {
            $employee = DB::transaction(function () use (&$storedKey, $actor, $data, $photo, $prepared, $temporaryPassword) {
                $companyId = (int) $actor->company_id; // selalu dari pengguna yang login
                $email = Str::lower(trim($data['email']));

                $file = $this->files->storeImage(
                    $actor,
                    FilePurpose::FACE_REFERENCE,
                    $prepared->binary,
                    $photo->getClientOriginalName(),
                );
                $storedKey = $file->storage_key;

                $account = new User();
                $account->forceFill([
                    'company_id' => $companyId,
                    'role' => UserRole::EMPLOYEE,
                    'email' => $email,
                    'password_hash' => $temporaryPassword, // di-hash oleh cast 'hashed'
                    'status' => AccountStatus::ACTIVE,
                    'must_change_password' => true,
                ])->save();

                $code = filled($data['employee_code'] ?? null)
                    ? $data['employee_code']
                    : $this->codes->next($companyId);

                $employee = Employee::createWithFace(
                    [
                        ...Arr::only($data, ['full_name', 'phone', 'job_title', 'category', 'start_date']),
                        'employee_code' => $code,
                        'email' => $email,
                    ],
                    $companyId,
                    $account,
                    $file,
                    $prepared->embedding->vector,
                    $prepared->embedding->modelVersion,
                    $actor,
                );

                $this->audit->record($actor, AuditAction::CREATE, $employee, new: [
                    'employee_code' => $employee->employee_code,
                    'full_name' => $employee->full_name,
                    'email' => $employee->email,
                    'phone' => $employee->phone,
                    'job_title' => $employee->job_title,
                    'category' => $employee->category->value,
                    'start_date' => $employee->start_date->toDateString(),
                    'status' => $employee->status->value,
                    'user_id' => $account->id,
                ]);

                $this->audit->record($actor, AuditAction::FACE_ENROLLED, $employee, new: [
                    'face_photo_file_id' => $file->id,
                    'face_model_version' => $prepared->embedding->modelVersion,
                ]);

                return $employee;
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->files->deleteQuietly($storedKey);

            throw $this->translateUniqueViolation($e);
        } catch (Throwable $e) {
            // Transaksi sudah dibatalkan; berkas fisiknya perlu dibersihkan sendiri
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }

        return ['employee' => $employee, 'temporary_password' => $temporaryPassword];
    }
}
