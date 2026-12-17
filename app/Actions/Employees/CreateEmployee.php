<?php

namespace App\Actions\Employees;

use App\Actions\Employees\Concerns\TranslatesUniqueViolations;
use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Employees\EmployeePhoto;
use App\Services\Employees\EmployeeRelationSync;
use App\Services\FileStorage;
use App\Support\CompanyTime;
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
        private readonly AuditLogger $audit,
        private readonly EmployeePhoto $photos,
        private readonly EmployeeRelationSync $relations,
        private readonly FileStorage $files,
    ) {}

    /**
     * Membuat akun login, data karyawan, penempatan kantor, kontak darurat, dan foto (opsional) dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data  hasil validated() tanpa photo
     * @return array{employee: Employee, temporary_password: string|null} kata sandi hanya dikembalikan bila dibuat sistem
     */
    public function execute(User $actor, array $data, ?UploadedFile $photo): array
    {
        $companyId = (int) $actor->company_id;

        // Pemeriksaan dan pekerjaan berat dilakukan sebelum transaksi dibuka
        $this->relations->assertLocations($companyId, $data['location_ids']);
        $this->relations->assertWorkSchedule($companyId, $data['work_schedule_id'] ?? null);

        $binary = $photo === null ? null : $this->photos->prepare($photo);
        $generated = blank($data['password'] ?? null);
        $password = $generated ? TemporaryPassword::generate() : (string) $data['password'];
        $storedKey = null;

        try {
            $employee = DB::transaction(function () use (&$storedKey, $actor, $companyId, $data, $photo, $binary, $password) {
                $email = Str::lower(trim($data['email']));

                $file = $binary === null ? null : $this->photos->store($actor, $binary, $photo->getClientOriginalName());
                $storedKey = $file?->storage_key;

                $account = new User();
                $account->forceFill([
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'role' => UserRole::EMPLOYEE,
                    'email' => $email,
                    'password_hash' => $password, // di-hash oleh cast 'hashed'
                    'status' => AccountStatus::ACTIVE,
                    'must_change_password' => true,
                ])->save();

                $employee = new Employee();
                $employee->fill(Arr::only($data, $employee->getFillable()));
                $employee->forceFill([
                    'company_id' => $companyId,
                    'user_id' => $account->id,
                    'email' => $email,
                    'status' => AccountStatus::ACTIVE,
                    'photo_file_id' => $file?->id,
                    'start_date' => $data['start_date'] ?? CompanyTime::today($actor->company->timezone),
                    'category' => $data['category'] ?? 'staf_kantor',
                ])->save();

                $this->relations->syncLocations($actor, $employee, $data['location_ids']);
                $this->relations->syncEmergencyContacts($employee, $data['emergency_contacts'] ?? null);

                $this->audit->record($actor, AuditAction::CREATE, $employee, new: $employee->auditSnapshot());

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

        return ['employee' => $employee, 'temporary_password' => $generated ? $password : null];
    }
}
