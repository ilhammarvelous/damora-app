<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentEmployeeStatus;
use App\Enums\AssignmentStatus;
use App\Enums\AuditAction;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentStaffing;
use App\Services\AuditLogger;
use App\Support\CompanyTime;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateAssignment
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AssignmentStaffing $staffing,
    ) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     * @return array{assignment: Assignment, conflicts: list<array<string, mixed>>}
     */
    public function execute(User $actor, array $data): array
    {
        $companyId = (int) $actor->company_id;
        $timezone = $actor->company->timezone;

        $start = CompanyTime::parse((string) $data['start_at'], $timezone)?->utc();
        $end = CompanyTime::parse((string) $data['end_at'], $timezone)?->utc();

        if ($start === null || $end === null) {
            throw ValidationException::withMessages(['start_at' => 'Waktu mulai atau selesai tidak valid.']);
        }

        $employees = $this->staffing->eligible($companyId, $data['employee_ids']);

        return DB::transaction(function () use ($actor, $companyId, $data, $start, $end, $employees) {
            $assignment = new Assignment();
            $assignment->fill(Arr::only($data, ['title', 'description', 'address', 'latitude', 'longitude', 'radius_m']));
            $assignment->forceFill([
                'company_id' => $companyId, // selalu dari pengguna yang login
                'start_at' => $start,
                'end_at' => $end,
                'status' => AssignmentStatus::ASSIGNED,
                'created_by' => $actor->id,
            ])->save();

            $now = now();
            DB::table('assignment_employees')->insert(
                $employees->keys()->map(fn (int $id) => [
                    'assignment_id' => $assignment->id,
                    'employee_id' => $id,
                    'status' => AssignmentEmployeeStatus::ASSIGNED->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all(),
            );

            $this->audit->record(
                $actor,
                AuditAction::CREATE,
                $assignment,
                new: $assignment->auditSnapshot() + ['employee_ids' => $employees->keys()->all()],
            );

            return [
                'assignment' => $assignment,
                'conflicts' => $this->staffing->conflicts($companyId, $employees->keys()->all(), $start, $end, $assignment->id),
            ];
        });
    }
}
