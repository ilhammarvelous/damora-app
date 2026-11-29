<?php

namespace App\Actions\Holidays;

use App\Enums\AuditAction;
use App\Models\Holiday;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

final class DeleteHoliday
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Holiday $holiday): void
    {
        DB::transaction(function () use ($actor, $holiday) {
            $snapshot = $holiday->auditSnapshot();

            $holiday->delete();

            $this->audit->record($actor, AuditAction::DELETE, $holiday, old: $snapshot);
        });
    }
}
