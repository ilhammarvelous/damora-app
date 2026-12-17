<?php

namespace App\Actions\OvertimeRules;

use App\Enums\AuditAction;
use App\Models\OvertimeRule;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payroll\PayrollLock;
use App\Support\CompanyTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteOvertimeRule
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Hanya versi yang belum berlaku yang bisa dihapus, dan perusahaan harus tetap punya aturan yang berlaku.
     */
    public function execute(User $actor, OvertimeRule $rule): void
    {
        $companyId = (int) $actor->company_id;
        $today = CompanyTime::today($actor->company->timezone);
        $from = $rule->effective_from->toDateString();

        if ($from <= $today) {
            throw ValidationException::withMessages([
                'rule' => 'Versi yang sudah berlaku tidak bisa dihapus karena dipakai perhitungan lembur dan gaji. Buat versi baru untuk menggantinya.',
            ]);
        }

        $this->lock->assertEffectiveAfterFinal($companyId, $from, 'rule');

        try {
            DB::transaction(function () use ($actor, $companyId, $rule, $today) {
                $hasCurrent = OvertimeRule::query()->where('company_id', $companyId)->where('effective_from', '<=', $today)->exists();

                if (! $hasCurrent) {
                    throw ValidationException::withMessages(['rule' => 'Perusahaan harus tetap punya aturan lembur yang berlaku saat ini.']);
                }

                $snapshot = $rule->auditSnapshot();

                $rule->delete();

                $this->audit->record($actor, AuditAction::DELETE, $rule, old: $snapshot);
            });
        } catch (QueryException $e) {
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['rule' => 'Versi ini sudah dipakai catatan lembur sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
