<?php

namespace App\Actions\EmployeeGroups;

use App\Enums\AuditAction;
use App\Models\EmployeeGroup;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateEmployeeGroup
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): EmployeeGroup
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $group = new EmployeeGroup();
                $group->fill(['name' => $data['name']]);
                $group->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $group, new: $group->auditSnapshot());

                return $group;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama kelompok sudah dipakai di perusahaan Anda.']);
        }
    }
}
