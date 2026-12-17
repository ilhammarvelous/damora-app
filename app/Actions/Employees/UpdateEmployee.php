<?php

namespace App\Actions\Employees;

use App\Actions\Employees\Concerns\TranslatesUniqueViolations;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Employees\EmployeePhoto;
use App\Services\Employees\EmployeeRelationSync;
use App\Services\FileStorage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class UpdateEmployee
{
    use TranslatesUniqueViolations;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmployeePhoto $photos,
        private readonly EmployeeRelationSync $relations,
        private readonly FileStorage $files,
    ) {}

    /**
     * Isian yang tidak dikirim tidak diubah; isian yang dikirim kosong dikosongkan (kecuali yang wajib).
     * Kata sandi kosong berarti tidak diubah.
     *
     * @param  array<string, mixed>  $data  hasil validated() tanpa photo dan remove_photo
     */
    public function execute(User $actor, Employee $employee, array $data, ?UploadedFile $photo, bool $removePhoto): Employee
    {
        $companyId = (int) $actor->company_id;

        $this->relations->assertLocations($companyId, $data['location_ids'], $employee->locationIds());
        $this->relations->assertWorkSchedule($companyId, $data['work_schedule_id'] ?? null, $employee->work_schedule_id);

        $binary = $photo === null ? null : $this->photos->prepare($photo);
        $storedKey = null;

        try {
            return DB::transaction(function () use (&$storedKey, $actor, $employee, $data, $photo, $binary, $removePhoto) {
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();
                $employee->refresh();

                $before = $employee->auditSnapshot();
                $email = Str::lower(trim($data['email']));

                $input = Arr::only($data, $employee->getFillable());
                // Kolom wajib di basis data tidak dikosongkan
                foreach (['start_date', 'category'] as $required) {
                    if (($input[$required] ?? null) === null) {
                        unset($input[$required]);
                    }
                }

                $employee->fill($input);
                $employee->email = $email;

                // Foto: diganti atau dihapus. Foto lama tidak dihapus, hanya dijadwalkan sesuai masa simpan.
                $oldPhoto = $employee->photo;
                $retire = null;

                if ($binary !== null) {
                    $file = $this->photos->store($actor, $binary, $photo->getClientOriginalName());
                    $storedKey = $file->storage_key;
                    $employee->photo_file_id = $file->id;
                    $retire = $oldPhoto;
                } elseif ($removePhoto && $oldPhoto !== null) {
                    $employee->photo_file_id = null;
                    $retire = $oldPhoto;
                }

                if ($employee->isDirty()) {
                    $employee->save();
                }

                $retire?->scheduleRetention(now()->addMonths(Employee::PHOTO_RETENTION_MONTHS));

                // Email karyawan dan email login selalu sama
                $account = $employee->user;
                if ($account->email !== $email) {
                    $account->forceFill(['email' => $email])->save();
                }

                if (filled($data['password'] ?? null)) {
                    $account->forceFill(['password_hash' => $data['password'], 'must_change_password' => true])->save();

                    // Kata sandinya sendiri tidak pernah dicatat
                    $this->audit->record(
                        $actor, AuditAction::UPDATE, $account,
                        ['must_change_password' => false], ['must_change_password' => true],
                        'Kata sandi diatur ulang oleh owner.',
                    );
                }

                $this->relations->syncLocations($actor, $employee, $data['location_ids']);

                if (array_key_exists('emergency_contacts', $data)) {
                    $this->relations->syncEmergencyContacts($employee, $data['emergency_contacts']);
                }

                $employee->unsetRelation('photo');
                $after = $employee->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                // Tidak ada yang berubah: tidak perlu mencatat audit
                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $employee, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $employee;
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->files->deleteQuietly($storedKey);

            throw $this->translateUniqueViolation($e);
        } catch (Throwable $e) {
            $this->files->deleteQuietly($storedKey);

            throw $e;
        }
    }
}
