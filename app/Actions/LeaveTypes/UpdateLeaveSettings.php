<?php

namespace App\Actions\LeaveTypes;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

final class UpdateLeaveSettings
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Hak cuti per tahun dan kuota izin per bulan (kosong = tanpa batas).
     *
     * @param  array<string, mixed>  $data  annual_leave_days, monthly_izin_quota_days
     */
    public function execute(User $actor, array $data): void
    {
        DB::transaction(function () use ($actor, $data) {
            $company = $actor->company;
            $company->refresh();

            $before = ['annual_leave_days' => (int) $company->annual_leave_days, 'monthly_izin_quota_days' => $company->monthly_izin_quota_days === null ? null : (float) $company->monthly_izin_quota_days];
            $after = [
                'annual_leave_days' => (int) $data['annual_leave_days'],
                'monthly_izin_quota_days' => blank($data['monthly_izin_quota_days'] ?? null) ? null : (float) $data['monthly_izin_quota_days'],
            ];

            if ($before === $after) {
                return;
            }

            $company->forceFill($after)->save();

            $this->audit->record($actor, AuditAction::UPDATE, $company, $before, $after, 'Pengaturan izin dan cuti diubah.');
        });
    }
}
