<?php

namespace App\Actions\PayRates;

use App\Enums\AuditAction;
use App\Models\EmployeePayRate;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payroll\PayrollLock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeletePayRate
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Menghapus tarif terakhir karyawan (untuk memperbaiki kesalahan). Tarif sebelumnya dibuka kembali.
     */
    public function execute(User $actor, EmployeePayRate $rate): void
    {
        $companyId = (int) $actor->company_id;

        DB::transaction(function () use ($actor, $companyId, $rate) {
            DB::table('employees')->where('id', $rate->employee_id)->lockForUpdate()->first();

            $rates = EmployeePayRate::query()
                ->where('company_id', $companyId)
                ->where('employee_id', $rate->employee_id)
                ->orderByDesc('effective_from')
                ->get();

            if ($rates->first()?->id !== $rate->id) {
                throw ValidationException::withMessages([
                    'pay_rate' => 'Hanya tarif terakhir yang bisa dihapus. Hapus tarif yang lebih baru terlebih dahulu.',
                ]);
            }

            $from = $rate->effective_from->toDateString();

            $this->lock->assertEffectiveAfterFinal($companyId, $from, 'pay_rate');

            $snapshot = $rate->auditSnapshot();
            $previous = $rates->get(1);

            $rate->delete();

            $this->audit->record($actor, AuditAction::DELETE, $rate, old: $snapshot);

            // Tarif sebelumnya dibuka kembali bila tadinya diakhiri oleh tarif yang dihapus
            if ($previous !== null
                && $previous->effective_until !== null
                && $previous->effective_until->toDateString() === Carbon::parse($from)->subDay()->toDateString()) {
                $old = $previous->effective_until->toDateString();

                $previous->forceFill(['effective_until' => null])->save();

                $this->audit->record($actor, AuditAction::UPDATE, $previous, ['effective_until' => $old], ['effective_until' => null], 'Dibuka kembali karena tarif berikutnya dihapus.');
            }
        });
    }
}
