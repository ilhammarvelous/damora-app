<?php

namespace App\Services\Leave;

use App\Enums\AccountStatus;
use App\Enums\LeaveKind;
use App\Enums\LeaveRequestStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Validation\ValidationException;

class LeaveRequestRules
{
    public function __construct(private readonly LeaveDayCalculator $calculator) {}

    /**
     * Cuti: jenis dari master. Izin: jenis diketik bebas.
     *
     * @param  array<string, mixed>  $data
     * @return array{type: ?LeaveType, label: string}
     *
     * @throws ValidationException
     */
    public function typeAndLabel(int $companyId, LeaveKind $kind, array $data): array
    {
        if ($kind === LeaveKind::CUTI) {
            $type = LeaveType::query()->where('company_id', $companyId)->find((int) ($data['leave_type_id'] ?? 0));

            if ($type === null) {
                throw ValidationException::withMessages(['leave_type_id' => 'Jenis cuti tidak ditemukan.']);
            }

            return ['type' => $type, 'label' => $type->name];
        }

        $label = trim((string) ($data['absence_label'] ?? ''));

        if ($label === '') {
            throw ValidationException::withMessages(['absence_label' => 'Jenis izin wajib diisi.']);
        }

        return ['type' => null, 'label' => $label];
    }

    /** @throws ValidationException */
    public function activeEmployee(int $companyId, int $employeeId): Employee
    {
        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employee = Employee::listing()->where('employees.company_id', $companyId)->where('employees.id', $employeeId)->first();

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan tidak ditemukan.']);
        }

        if ($employee->status !== AccountStatus::ACTIVE) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan nonaktif tidak bisa mengajukan izin atau cuti.']);
        }

        return $employee;
    }

    /**
     * Hari kerja terjadwal dalam rentang; tanpa satu pun hari kerja, pengajuan ditolak.
     *
     * @return list<array{date: string, schedule_id: int|null}>
     *
     * @throws ValidationException
     */
    public function days(Employee $employee, string $from, string $to): array
    {
        $days = $this->calculator->workDays($employee, $from, $to);

        if ($days === []) {
            throw ValidationException::withMessages([
                'start_date' => 'Rentang tanggal tidak berisi hari kerja karyawan (hari libur, bukan hari kerja, atau jadwal belum ditetapkan).',
            ]);
        }

        return $days;
    }

    /** @throws ValidationException */
    public function assertNoOverlap(int $companyId, int $employeeId, string $from, string $to, ?int $exceptId = null): void
    {
        $overlap = LeaveRequest::query()
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->whereIn('status', LeaveRequestStatus::activeValues())
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->overlapping($from, $to)
            ->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages([
                'start_date' => sprintf(
                    'Bertumpuk dengan pengajuan %s (%s sampai %s) yang masih diajukan atau disetujui. Selesaikan atau batalkan pengajuan itu lebih dulu.',
                    $overlap->absence_label,
                    $overlap->start_date->format('d/m/Y'),
                    $overlap->end_date->format('d/m/Y'),
                ),
            ]);
        }
    }
}
