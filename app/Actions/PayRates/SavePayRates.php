<?php

namespace App\Actions\PayRates;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\PayMethod;
use App\Models\Employee;
use App\Models\EmployeePayRate;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payroll\PayrollLock;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SavePayRates
{
    private const SQLSTATE_EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Menetapkan tarif baru untuk satu atau banyak karyawan, semua berhasil atau tidak ada yang tersimpan.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     * @return array{created: int, unchanged: int}
     *
     * @throws ValidationException
     */
    public function execute(User $actor, array $data): array
    {
        $companyId = (int) $actor->company_id;
        $from = (string) $data['effective_from'];
        $method = PayMethod::from((string) $data['pay_method']);
        $base = (int) $data['base_rate'];
        $overtime = (int) $data['overtime_rate_per_hour'];

        $this->lock->assertEffectiveAfterFinal($companyId, $from, 'effective_from');

        $ids = collect($data['employee_ids'])->map(fn ($id) => (int) $id)->unique()->values();

        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employees = Employee::listing()
            ->where('employees.company_id', $companyId)
            ->whereIn('employees.id', $ids)
            ->get()
            ->keyBy('id');

        if ($employees->count() !== $ids->count()) {
            throw ValidationException::withMessages(['employee_ids' => 'Ada karyawan yang tidak ditemukan.']);
        }

        $inactive = $employees->filter(fn (Employee $e) => $e->status !== AccountStatus::ACTIVE);
        if ($inactive->isNotEmpty()) {
            throw ValidationException::withMessages(['employee_ids' => 'Karyawan nonaktif tidak bisa diberi tarif baru: '.$this->names($inactive).'.']);
        }

        $early = $employees->filter(fn (Employee $e) => $e->start_date->toDateString() > $from);
        if ($early->isNotEmpty()) {
            throw ValidationException::withMessages(['effective_from' => 'Tanggal berlaku tidak boleh sebelum tanggal mulai bekerja: '.$this->names($early).'.']);
        }

        try {
            return DB::transaction(function () use ($actor, $companyId, $from, $method, $base, $overtime, $ids, $employees) {
                // Satu perubahan tarif pada satu waktu untuk karyawan yang sama
                DB::table('employees')->whereIn('id', $ids->all())->orderBy('id')->lockForUpdate()->get(['id']);

                $latest = EmployeePayRate::query()
                    ->where('company_id', $companyId)
                    ->whereIn('employee_id', $ids->all())
                    ->orderByDesc('effective_from')
                    ->get()
                    ->groupBy('employee_id')
                    ->map(fn (Collection $rows) => $rows->first());

                $stale = $employees->filter(fn (Employee $e) => ($l = $latest->get($e->id)) !== null && $l->effective_from->toDateString() >= $from);
                if ($stale->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'Sudah ada tarif yang mulai berlaku pada atau setelah tanggal ini untuk: '.$this->names($stale).'. Pilih tanggal yang lebih akhir.',
                    ]);
                }

                $closeOn = Carbon::parse($from)->subDay()->toDateString();
                $created = 0;
                $unchanged = 0;

                foreach ($employees as $employee) {
                    /** @var EmployeePayRate|null $previous */
                    $previous = $latest->get($employee->id);

                    if ($previous !== null
                        && $previous->effective_until === null
                        && $previous->pay_method === $method
                        && (int) $previous->base_rate === $base
                        && (int) $previous->overtime_rate_per_hour === $overtime) {
                        $unchanged++;

                        continue;
                    }

                    if ($previous !== null && ($previous->effective_until === null || $previous->effective_until->toDateString() >= $from)) {
                        $oldUntil = $previous->effective_until?->toDateString();

                        $previous->forceFill(['effective_until' => $closeOn])->save();

                        $this->audit->record(
                            $actor,
                            AuditAction::UPDATE,
                            $previous,
                            ['effective_until' => $oldUntil],
                            ['effective_until' => $closeOn],
                            'Diakhiri otomatis oleh tarif baru.',
                        );
                    }

                    $rate = new EmployeePayRate();
                    $rate->fill([
                        'pay_method' => $method->value,
                        'base_rate' => $base,
                        'overtime_rate_per_hour' => $overtime,
                        'effective_from' => $from,
                    ]);
                    $rate->forceFill([
                        'company_id' => $companyId, // selalu dari pengguna yang login
                        'employee_id' => $employee->id,
                        'effective_until' => null,
                        'created_by' => $actor->id,
                    ])->save();

                    $this->audit->record($actor, AuditAction::CREATE, $rate, new: $rate->auditSnapshot());

                    $created++;
                }

                return ['created' => $created, 'unchanged' => $unchanged];
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila dua permintaan lolos pemeriksaan bersamaan
            if ($e->getCode() === self::SQLSTATE_EXCLUSION_VIOLATION) {
                throw ValidationException::withMessages(['effective_from' => 'Rentang tarif bertumpuk dengan tarif lain. Coba lagi.']);
            }

            throw $e;
        }
    }

    /** @param  Collection<int, Employee>  $employees */
    private function names(Collection $employees): string
    {
        $shown = $employees->take(3)->map(fn (Employee $e) => "{$e->full_name} ({$e->employee_code})")->implode(', ');
        $rest = $employees->count() - 3;

        return $shown.($rest > 0 ? " dan {$rest} karyawan lainnya" : '');
    }
}
