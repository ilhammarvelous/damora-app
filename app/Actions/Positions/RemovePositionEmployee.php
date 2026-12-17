<?php

namespace App\Actions\Positions;

use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RemovePositionEmployee
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $actor, Position $position, Employee $employee): void
    {
        DB::transaction(function () use ($actor, $position, $employee) {
            DB::table('positions')->where('id', $position->id)->lockForUpdate()->first();

            $updated = DB::table('employees')
                ->where('id', $employee->id)
                ->where('position_id', $position->id)
                ->update(['position_id' => null, 'updated_at' => now()]);

            if ($updated === 0) {
                throw ValidationException::withMessages(['employee' => 'Karyawan ini tidak memegang jabatan tersebut.']);
            }

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $position,
                old: ['removed_employee_ids' => [(int) $employee->id]],
                reason: 'Karyawan dikeluarkan dari jabatan.',
            );
        });
    }
}
