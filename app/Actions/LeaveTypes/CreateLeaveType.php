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

final class CreateLeaveType
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): LeaveType
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $type = new LeaveType();
                $type->fill(Arr::only($data, ['name', 'category', 'requires_attachment', 'is_paid']));
                $type->forceFill([
                    'company_id' => $actor->company_id, // selalu dari pengguna yang login
                    'counts_toward_quota' => (bool) $data['counts_toward_quota'],
                    'monthly_quota_days' => $data['counts_toward_quota'] ? number_format((float) $data['monthly_quota_days'], 1, '.', '') : null,
                    'is_active' => true,
                ])->save();

                $this->audit->record($actor, AuditAction::CREATE, $type, new: $type->auditSnapshot());

                return $type;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jenis izin sudah dipakai di perusahaan Anda.']);
        }
    }
}
