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
     * Perubahan kuota dan aturan hanya berlaku untuk pengajuan berikutnya; pengajuan yang sudah disetujui tidak dihitung ulang.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, LeaveType $type, array $data): LeaveType
    {
        try {
            return DB::transaction(function () use ($actor, $type, $data) {
                $before = $type->auditSnapshot();

                $type->fill(Arr::only($data, ['name', 'category', 'requires_attachment', 'is_paid']));
                $type->forceFill([
                    'counts_toward_quota' => (bool) $data['counts_toward_quota'],
                    'monthly_quota_days' => $data['counts_toward_quota'] ? number_format((float) $data['monthly_quota_days'], 1, '.', '') : null,
                ]);

                if ($type->isDirty()) {
                    $type->save();
                }

                $after = $type->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                // Tidak ada yang berubah: tidak perlu mencatat audit
                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $type, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $type;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jenis izin sudah dipakai di perusahaan Anda.']);
        }
    }
}
