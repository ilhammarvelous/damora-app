<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\LeaveType;
use Illuminate\Database\Seeder;
use RuntimeException;

class LeaveTypeSeeder extends Seeder
{
    private const COMPANY_NAME = 'PT Damora Jaya Abadi';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LeaveTypeSeeder tidak boleh dijalankan di produksi.');
        }

        $company = Company::where('name', self::COMPANY_NAME)->first();

        if ($company === null) {
            throw new RuntimeException('Jalankan CompanySeeder terlebih dahulu.');
        }

        $types = [
            // name, category, kuota bulanan (null = tidak dihitung ke kuota), berbayar, wajib lampiran
            ['Izin', 'izin', 3.0, true, false],
            ['Sakit', 'sakit', null, true, false],
            ['Cuti Tahunan', 'cuti', null, true, false],
        ];

        foreach ($types as [$name, $category, $quota, $paid, $attachment]) {
            if (LeaveType::query()->where('company_id', $company->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                continue;
            }

            (new LeaveType())->forceFill([
                'company_id' => $company->id,
                'name' => $name,
                'category' => $category,
                'counts_toward_quota' => $quota !== null,
                'monthly_quota_days' => $quota,
                'is_paid' => $paid,
                'requires_attachment' => $attachment,
                'is_active' => true,
            ])->save();

            $this->command?->info("Jenis izin dibuat: {$name}");
        }
    }
}
