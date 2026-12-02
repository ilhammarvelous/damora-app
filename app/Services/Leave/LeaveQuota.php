<?php

namespace App\Services\Leave;

use App\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LeaveQuota
{
    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Hari yang sudah terpakai (pengajuan disetujui) pada bulan kalender tertentu, bulan berformat Y-m.
     */
    public function usedDays(int $employeeId, int $leaveTypeId, string $month, ?int $exceptLeaveRequestId = null): int
    {
        $from = $month.'-01';
        $to = Carbon::parse($from)->endOfMonth()->toDateString();

        return DB::table('attendance_days as d')
            ->join('leave_requests as r', 'r.id', '=', 'd.leave_request_id')
            ->where('d.employee_id', $employeeId)
            ->where('r.leave_type_id', $leaveTypeId)
            ->where('r.status', 'disetujui')
            ->whereBetween('d.work_date', [$from, $to])
            ->when($exceptLeaveRequestId, fn ($query) => $query->where('r.id', '!=', $exceptLeaveRequestId))
            ->count();
    }

    /**
     * Peringatan bila hari yang diajukan membuat pemakaian bulanan melebihi kuota. Kosong bila aman
     * atau jenis izin tidak dihitung ke kuota. Hanya peringatan: pengajuan tidak ditolak.
     *
     * @param  list<string>  $dates  tanggal kerja pengajuan (Y-m-d)
     */
    public function warningFor(LeaveType $type, int $employeeId, array $dates, ?int $exceptLeaveRequestId = null): string
    {
        if (! $type->counts_toward_quota || $type->monthly_quota_days === null) {
            return '';
        }

        $quota = (float) $type->monthly_quota_days;
        $parts = [];

        foreach (collect($dates)->countBy(fn (string $date) => substr($date, 0, 7)) as $month => $count) {
            $total = $this->usedDays($employeeId, (int) $type->id, (string) $month, $exceptLeaveRequestId) + $count;

            if ($total > $quota) {
                $excess = $total - $quota;
                $parts[] = sprintf(
                    'pemakaian %s pada %s menjadi %s hari dari kuota %s hari; kelebihan %s hari akan dipotong saat penggajian',
                    $type->name,
                    $this->monthLabel((string) $month),
                    $this->number($total),
                    $this->number($quota),
                    $this->number($excess),
                );
            }
        }

        return $parts === [] ? '' : ' Perhatian: '.implode('. Perhatian: ', $parts).'.';
    }

    public function monthLabel(string $month): string
    {
        [$year, $number] = array_map('intval', explode('-', $month));

        return self::MONTHS[$number].' '.$year;
    }

    private function number(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
    }
}
