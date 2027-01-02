<?php

namespace App\Actions\LeaveTypes;

use App\Enums\AuditAction;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateLeaveType
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  name, days */
    public function execute(User $actor, array $data): LeaveType
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $type = new LeaveType();
                $type->fill($data);
                $type->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $type, new: $type->auditSnapshot());

                return $type;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jenis cuti sudah dipakai di perusahaan Anda.']);
        }
    }
}
