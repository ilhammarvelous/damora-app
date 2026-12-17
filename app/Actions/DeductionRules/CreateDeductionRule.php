<?php

namespace App\Actions\DeductionRules;

use App\Enums\AuditAction;
use App\Enums\DeductionAmountType;
use App\Enums\DeductionRuleType;
use App\Models\DeductionRule;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payroll\PayrollLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateDeductionRule
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Membuat versi aturan potongan baru untuk satu jenis. Mematikan aturan berarti versi baru yang nonaktif.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): DeductionRule
    {
        $companyId = (int) $actor->company_id;
        $from = (string) $data['effective_from'];
        $type = DeductionRuleType::from((string) $data['rule_type']);
        $amountType = DeductionAmountType::from((string) $data['amount_type']);
        $isLate = $type === DeductionRuleType::LATE;

        $this->lock->assertEffectiveAfterFinal($companyId, $from, 'effective_from');

        try {
            return DB::transaction(function () use ($actor, $companyId, $data, $type, $amountType, $isLate, $from) {
                $rule = new DeductionRule();
                $rule->fill([
                    'rule_type' => $type->value,
                    'is_active' => (bool) $data['is_active'],
                    // interval dan toleransi hanya milik potongan terlambat
                    'interval_minutes' => $isLate ? (int) $data['interval_minutes'] : null,
                    'tolerance_minutes' => $isLate ? (int) ($data['tolerance_minutes'] ?? 0) : 0,
                    'amount_type' => $amountType->value,
                    'amount' => number_format((float) $data['amount'], 2, '.', ''),
                    'effective_from' => $from,
                ]);
                $rule->forceFill(['company_id' => $companyId, 'created_by' => $actor->id])->save();

                $this->audit->record($actor, AuditAction::CREATE, $rule, new: $rule->auditSnapshot());

                return $rule;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['effective_from' => 'Sudah ada versi aturan untuk jenis ini yang berlaku mulai tanggal tersebut.']);
        }
    }
}
