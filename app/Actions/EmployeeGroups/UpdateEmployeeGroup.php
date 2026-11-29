<?php

namespace App\Actions\EmployeeGroups;

use App\Enums\AuditAction;
use App\Models\EmployeeGroup;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateEmployeeGroup
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, EmployeeGroup $group, array $data): EmployeeGroup
    {
        try {
            return DB::transaction(function () use ($actor, $group, $data) {
                $before = $group->auditSnapshot();

                $group->fill(['name' => $data['name']]);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $group->isDirty()) {
                    return $group;
                }

                $group->save();

                $this->audit->record($actor, AuditAction::UPDATE, $group, $before, $group->auditSnapshot());

                return $group;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama kelompok sudah dipakai di perusahaan Anda.']);
        }
    }
}
