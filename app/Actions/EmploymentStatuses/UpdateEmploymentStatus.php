<?php

namespace App\Actions\EmploymentStatuses;

use App\Enums\AuditAction;
use App\Models\EmploymentStatus;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateEmploymentStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, EmploymentStatus $status, array $data): EmploymentStatus
    {
        try {
            return DB::transaction(function () use ($actor, $status, $data) {
                $before = $status->auditSnapshot();

                $status->fill($data);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $status->isDirty()) {
                    return $status;
                }

                $status->save();

                $after = $status->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $status, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $status;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama status karyawan sudah dipakai di perusahaan Anda.']);
        }
    }
}
