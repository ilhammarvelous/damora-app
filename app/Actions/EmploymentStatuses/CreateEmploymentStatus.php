<?php

namespace App\Actions\EmploymentStatuses;

use App\Enums\AuditAction;
use App\Models\EmploymentStatus;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateEmploymentStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): EmploymentStatus
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $status = new EmploymentStatus();
                $status->fill($data);
                $status->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $status, new: $status->auditSnapshot());

                return $status;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama status karyawan sudah dipakai di perusahaan Anda.']);
        }
    }
}
