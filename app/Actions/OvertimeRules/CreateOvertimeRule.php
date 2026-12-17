<?php

namespace App\Actions\OvertimeRules;

use App\Enums\AuditAction;
use App\Enums\OvertimeRoundingMode;
use App\Models\OvertimeRule;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payroll\PayrollLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateOvertimeRule
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Membuat versi aturan lembur baru. Versi lama tidak diubah karena catatan lembur merujuknya.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): OvertimeRule
    {
        $companyId = (int) $actor->company_id;
        $from = (string) $data['effective_from'];
        $mode = OvertimeRoundingMode::from((string) $data['rounding_mode']);

        $this->lock->assertEffectiveAfterFinal($companyId, $from, 'effective_from');

        try {
            return DB::transaction(function () use ($actor, $companyId, $data, $mode, $from) {
                $rule = new OvertimeRule();
                $rule->fill([
                    'rounding_mode' => $mode->value,
                    // tanpa pembulatan: interval tidak dipakai, disimpan 1 menit
                    'rounding_interval_minutes' => $mode === OvertimeRoundingMode::NONE ? 1 : (int) $data['rounding_interval_minutes'],
                    'minimum_minutes' => (int) $data['minimum_minutes'],
                    'effective_from' => $from,
                ]);
                $rule->forceFill(['company_id' => $companyId, 'created_by' => $actor->id])->save();

                $this->audit->record($actor, AuditAction::CREATE, $rule, new: $rule->auditSnapshot());

                return $rule;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['effective_from' => 'Sudah ada versi aturan lembur yang berlaku mulai tanggal ini.']);
        }
    }
}
