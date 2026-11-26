<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class EmployeeCodeGenerator
{
    private const PREFIX = 'K';
    private const PAD = 3;

    /**
     * Nomor berikutnya (K001, K002, ...). Harus dipanggil di dalam transaksi:
     * baris perusahaan dikunci agar dua permintaan bersamaan tidak mendapat nomor yang sama.
     */
    public function next(int $companyId): string
    {
        DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();

        return $this->format($this->highest($companyId) + 1);
    }

    // Tebakan nomor berikutnya untuk ditampilkan di formulir (tanpa mengunci)
    public function peek(int $companyId): string
    {
        return $this->format($this->highest($companyId) + 1);
    }

    // Hanya kode berpola K + angka yang dihitung; kode buatan owner (mis. STAF-A) diabaikan
    private function highest(int $companyId): int
    {
        return (int) DB::table('employees')
            ->where('company_id', $companyId)
            ->whereRaw("employee_code ~ '^K[0-9]{1,9}$'")
            ->selectRaw('COALESCE(MAX(CAST(SUBSTRING(employee_code FROM 2) AS INTEGER)), 0) AS highest')
            ->value('highest');
    }

    private function format(int $number): string
    {
        return self::PREFIX.str_pad((string) $number, self::PAD, '0', STR_PAD_LEFT);
    }
}
