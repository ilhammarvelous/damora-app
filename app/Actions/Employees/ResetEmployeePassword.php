<?php

namespace App\Actions\Employees;

use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;

final class ResetEmployeePassword
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Membuat kata sandi sementara baru. Kata sandinya hanya dikembalikan sekali dan tidak tercatat di audit.
     */
    public function execute(User $actor, Employee $employee): string
    {
        $password = TemporaryPassword::generate();

        DB::transaction(function () use ($actor, $employee, $password) {
            $account = $employee->user;
            $account->forceFill(['password_hash' => $password, 'must_change_password' => true])->save();

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $account,
                ['must_change_password' => false],
                ['must_change_password' => true],
                'Kata sandi sementara dibuat ulang oleh owner.',
            );
        });

        return $password;
    }
}
