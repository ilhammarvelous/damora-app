<?php

namespace App\Actions\LeaveTypes;

use App\Enums\AuditAction;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

final class SetLeaveTypeActive
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, LeaveType $type, bool $active): LeaveType
    {
        if ($type->is_active === $active) {
            return $type;
        }

        return DB::transaction(function () use ($actor, $type, $active) {
            $type->forceFill(['is_active' => $active])->save();

            $this->audit->record(
                $actor,
                $active ? AuditAction::ACTIVATE : AuditAction::DEACTIVATE,
                $type,
                ['is_active' => ! $active],
                ['is_active' => $active],
            );

            return $type;
        });
    }
}
