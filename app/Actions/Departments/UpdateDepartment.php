<?php

namespace App\Actions\Departments;

use App\Enums\AuditAction;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateDepartment
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, Department $department, array $data): Department
    {
        try {
            return DB::transaction(function () use ($actor, $department, $data) {
                $before = $department->auditSnapshot();

                $department->fill($data);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $department->isDirty()) {
                    return $department;
                }

                $department->save();

                $after = $department->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $department, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $department;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama departemen sudah dipakai di perusahaan Anda.']);
        }
    }
}
