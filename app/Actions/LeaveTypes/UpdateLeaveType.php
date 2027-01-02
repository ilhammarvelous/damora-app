<?php

namespace App\Actions\LeaveTypes;

use App\Enums\AuditAction;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateLeaveType
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Pengajuan lama menyimpan salinan nama jenisnya sendiri, jadi mengubah nama tidak mengubah riwayat.
     *
     * @param  array<string, mixed>  $data  name, days
     */
    public function execute(User $actor, LeaveType $type, array $data): LeaveType
    {
        try {
            return DB::transaction(function () use ($actor, $type, $data) {
                $before = $type->auditSnapshot();

                $type->fill($data);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $type->isDirty()) {
                    return $type;
                }

                $type->save();

                $after = $type->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                $this->audit->record($actor, AuditAction::UPDATE, $type, Arr::only($before, $changed), Arr::only($after, $changed));

                return $type;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jenis cuti sudah dipakai di perusahaan Anda.']);
        }
    }
}
