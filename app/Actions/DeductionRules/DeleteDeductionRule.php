<?php

namespace App\Actions\DeductionRules;

use App\Enums\AuditAction;
use App\Models\DeductionRule;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payroll\PayrollLock;
use App\Support\CompanyTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteDeductionRule
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Hanya versi yang belum berlaku yang bisa dihapus. Versi yang sudah berlaku mungkin sudah dipakai perhitungan gaji.
     */
    public function execute(User $actor, DeductionRule $rule): void
    {
        $companyId = (int) $actor->company_id;
        $today = CompanyTime::today($actor->company->timezone);
        $from = $rule->effective_from->toDateString();

        if ($from <= $today) {
            throw ValidationException::withMessages([
                'rule' => 'Versi yang sudah berlaku tidak bisa dihapus karena dipakai perhitungan gaji. Buat versi baru untuk menggantinya.',
            ]);
        }

        $this->lock->assertEffectiveAfterFinal($companyId, $from, 'rule');

        DB::transaction(function () use ($actor, $rule) {
            $snapshot = $rule->auditSnapshot();

            $rule->delete();

            $this->audit->record($actor, AuditAction::DELETE, $rule, old: $snapshot);
        });
    }
}
