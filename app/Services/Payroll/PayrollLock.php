<?php

namespace App\Services\Payroll;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollLock
{
    // Tanggal akhir periode gaji final terakhir (Y-m-d), atau null bila belum ada
    public function lastFinalEnd(int $companyId): ?string
    {
        $value = DB::table('payroll_periods')
            ->where('company_id', $companyId)
            ->where('status', 'final')
            ->max('end_date');

        return $value === null ? null : substr((string) $value, 0, 10);
    }

    /**
     * Perubahan pengaturan gaji hanya boleh berlaku setelah periode final terakhir,
     * supaya gaji yang sudah final tidak berubah diam-diam.
     *
     * @throws ValidationException
     */
    public function assertEffectiveAfterFinal(int $companyId, string $date, string $errorKey): void
    {
        $last = $this->lastFinalEnd($companyId);

        if ($last !== null && $date <= $last) {
            throw ValidationException::withMessages([
                $errorKey => 'Periode gaji sampai '.Carbon::parse($last)->format('d/m/Y').' sudah final, sehingga perubahan hanya bisa berlaku mulai setelah tanggal itu.',
            ]);
        }
    }
}
