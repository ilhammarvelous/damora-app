<?php

namespace App\Services\Leave;

use App\Enums\LeaveKind;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hak cuti tahunan dan kuota izin bulanan. Tidak pernah menolak pengajuan: hanya memberi peringatan.
 * Pemakaian dihitung dari hari izin pada kehadiran milik pengajuan yang disetujui.
 */
class LeaveBalance
{
    // Hak cuti bawaan perusahaan, dipakai karyawan yang haknya tidak diatur khusus
    public function defaultEntitlement(int $companyId): int
    {
        return (int) DB::table('companies')->where('id', $companyId)->value('annual_leave_days');
    }

    public function entitlementFor(int $companyId, int $employeeId): int
    {
        $own = DB::table('employees')->where('id', $employeeId)->where('company_id', $companyId)->value('annual_leave_days');

        return $own === null ? $this->defaultEntitlement($companyId) : (int) $own;
    }

    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, int|null> id karyawan => hak khusus (null = mengikuti bawaan)
     */
    public function overrides(array $employeeIds): Collection
    {
        return DB::table('employees')->whereIn('id', $employeeIds)->pluck('annual_leave_days', 'id')
            ->map(fn ($days) => $days === null ? null : (int) $days);
    }

    public function izinQuota(int $companyId): ?float
    {
        $value = DB::table('companies')->where('id', $companyId)->value('monthly_izin_quota_days');

        return $value === null ? null : (float) $value;
    }

    /** @return Collection<int, int> id karyawan => hari cuti disetujui pada tahun itu */
    // public function takenByEmployee(int $companyId, int $year): Collection
    // {
    //     return $this->usage($companyId, LeaveKind::CUTI, "{$year}-01-01", "{$year}-12-31")
    //         ->groupBy('a.employee_id')->selectRaw('a.employee_id, count(*) as total')->pluck('total', 'employee_id')
    //         ->map(fn ($total) => (int) $total);
    // }

    // public function takenCuti(int $companyId, int $employeeId, int $year, ?int $exceptLeaveId = null): int
    // {
    //     return (int) $this->usage($companyId, LeaveKind::CUTI, "{$year}-01-01", "{$year}-12-31")
    //         ->where('a.employee_id', $employeeId)
    //         ->when($exceptLeaveId, fn ($query) => $query->where('l.id', '!=', $exceptLeaveId))
    //         ->count();
    // }

    /** @return Collection<int, int> id karyawan => hari cuti disetujui pada pengajuan yang dimulai di tahun itu */
    public function takenByEmployee(int $companyId, int $year): Collection
    {
        return DB::table('leave_requests')
            ->where('company_id', $companyId)
            ->where('kind', LeaveKind::CUTI->value)
            ->where('status', 'disetujui')
            ->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"])
            ->groupBy('employee_id')
            ->selectRaw('employee_id, sum(total_days) as total')
            ->pluck('total', 'employee_id')
            ->map(fn ($total) => (int) round((float) $total));
    }

    public function takenCuti(int $companyId, int $employeeId, int $year, ?int $exceptLeaveId = null): int
    {
        return (int) round((float) DB::table('leave_requests')
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->where('kind', LeaveKind::CUTI->value)
            ->where('status', 'disetujui')
            ->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"])
            ->when($exceptLeaveId, fn ($query) => $query->where('id', '!=', $exceptLeaveId))
            ->sum('total_days'));
    }

    public function izinInMonth(int $companyId, int $employeeId, string $month, ?int $exceptLeaveId = null): int
    {
        $start = CarbonImmutable::parse("{$month}-01");

        return (int) $this->usage($companyId, LeaveKind::IZIN, $start->toDateString(), $start->endOfMonth()->toDateString())
            ->where('a.employee_id', $employeeId)
            ->when($exceptLeaveId, fn ($query) => $query->where('l.id', '!=', $exceptLeaveId))
            ->count();
    }

    /**
     * Peringatan (bukan penolakan) untuk satu pengajuan; kosong bila tidak ada.
     * $dates: hari kerja yang dihitung pengajuan ini.
     *
     * @param  list<string>  $dates
     */
    public function warnings(int $companyId, int $employeeId, LeaveKind $kind, ?LeaveType $type, array $dates, ?int $leaveId = null): string
    {
        $messages = [];

        if ($kind === LeaveKind::CUTI) {
            if ($type !== null && count($dates) > $type->days) {
                $messages[] = sprintf('Lama cuti %d hari melebihi batas jenis "%s" (%d hari).', count($dates), $type->name, $type->days);
            }

            // Seluruh cuti dihitung pada tahun tanggal mulainya
            $year = (int) substr(min($dates), 0, 4);
            $entitlement = $this->entitlementFor($companyId, $employeeId);
            $taken = $this->takenCuti($companyId, $employeeId, $year, $leaveId);

            if ($taken + count($dates) > $entitlement) {
                $messages[] = sprintf(
                    'Melebihi hak cuti tahun %d (hak %d hari, sudah diambil %d hari, pengajuan ini %d hari). Sisa cuti menjadi %d hari.',
                    $year, $entitlement, $taken, count($dates), $entitlement - $taken - count($dates),
                );
            }
        } else {
            $quota = $this->izinQuota($companyId);

            if ($quota !== null) {
                foreach (collect($dates)->groupBy(fn (string $date) => substr($date, 0, 7)) as $month => $inMonth) {
                    $used = $this->izinInMonth($companyId, $employeeId, (string) $month, $leaveId) + $inMonth->count();

                    if ($used > $quota) {
                        $messages[] = sprintf(
                            'Izin %s menjadi %d hari, melebihi kuota %s hari. Kelebihannya dipotong saat penggajian.',
                            CarbonImmutable::parse("{$month}-01")->locale('id')->translatedFormat('F Y'),
                            $used,
                            rtrim(rtrim(number_format($quota, 1, ',', ''), '0'), ','),
                        );
                    }
                }
            }
        }

        return implode(' ', $messages);
    }

    private function usage(int $companyId, LeaveKind $kind, string $from, string $to)
    {
        return DB::table('attendance_days as a')
            ->join('leave_requests as l', 'l.id', '=', 'a.leave_request_id')
            ->where('l.company_id', $companyId)
            ->where('l.kind', $kind->value)
            ->where('l.status', 'disetujui')
            ->where('a.status', 'izin')
            ->whereBetween('a.work_date', [$from, $to]);
    }
}
