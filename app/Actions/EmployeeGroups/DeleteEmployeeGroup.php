<?php

namespace App\Actions\EmployeeGroups;

use App\Enums\AuditAction;
use App\Models\EmployeeGroup;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteEmployeeGroup
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, EmployeeGroup $group): void
    {
        try {
            DB::transaction(function () use ($actor, $group) {
                if ($group->employees()->exists()) {
                    throw ValidationException::withMessages([
                        'group' => 'Kelompok masih memiliki anggota. Keluarkan semua anggota terlebih dahulu.',
                    ]);
                }

                if ($group->scheduleAssignments()->exists()) {
                    throw ValidationException::withMessages([
                        'group' => 'Kelompok sudah pernah dipakai penerapan shift sehingga tidak bisa dihapus. Cukup keluarkan semua anggotanya.',
                    ]);
                }

                $snapshot = $group->auditSnapshot();

                $group->delete();

                $this->audit->record($actor, AuditAction::DELETE, $group, old: $snapshot);
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila data baru terhubung ke kelompok ini tepat saat dihapus
            if ($e->getCode() === self::SQLSTATE_FOREIGN_KEY_VIOLATION) {
                throw ValidationException::withMessages(['group' => 'Kelompok masih dipakai data lain sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
