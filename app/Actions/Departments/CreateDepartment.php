<?php

namespace App\Actions\Departments;

use App\Enums\AuditAction;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateDepartment
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): Department
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $department = new Department();
                $department->fill($data);
                $department->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $department, new: $department->auditSnapshot());

                return $department;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama departemen sudah dipakai di perusahaan Anda.']);
        }
    }
}
