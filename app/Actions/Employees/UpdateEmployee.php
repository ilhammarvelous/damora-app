<?php

namespace App\Actions\Employees;

use App\Actions\Employees\Concerns\TranslatesUniqueViolations;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UpdateEmployee
{
    use TranslatesUniqueViolations;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, Employee $employee, array $data): Employee
    {
        try {
            return DB::transaction(function () use ($actor, $employee, $data) {
                $before = $this->snapshot($employee);
                $email = Str::lower(trim($data['email']));

                $employee->fill([
                    ...Arr::only($data, ['full_name', 'phone', 'job_title', 'category', 'start_date']),
                    // Kode yang dikosongkan tidak menghapus kode lama
                    'employee_code' => $data['employee_code'] ?? $employee->employee_code,
                    'email' => $email,
                ]);

                if ($employee->isDirty()) {
                    $employee->save();
                }

                // Email karyawan dan email login selalu sama
                $account = $employee->user;
                if ($account->email !== $email) {
                    $account->forceFill(['email' => $email])->save();
                }

                $after = $this->snapshot($employee);
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                // Tidak ada yang berubah: tidak perlu mencatat audit
                if ($changed === []) {
                    return $employee;
                }

                $this->audit->record($actor, AuditAction::UPDATE, $employee, Arr::only($before, $changed), Arr::only($after, $changed));

                return $employee;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->translateUniqueViolation($e);
        }
    }

    /** @return array<string, string|null> */
    private function snapshot(Employee $employee): array
    {
        return [
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->full_name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'job_title' => $employee->job_title,
            'category' => $employee->category->value,
            'start_date' => $employee->start_date->toDateString(),
        ];
    }
}
