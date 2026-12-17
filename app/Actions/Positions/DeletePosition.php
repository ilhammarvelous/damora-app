<?php

namespace App\Actions\Positions;

use App\Enums\AuditAction;
use App\Models\Position;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeletePosition
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Position $position): void
    {
        try {
            DB::transaction(function () use ($actor, $position) {
                DB::table('positions')->where('id', $position->id)->lockForUpdate()->first();

                $reason = $position->deleteBlockedReason();

                if ($reason !== null) {
                    throw ValidationException::withMessages(['position' => $reason]);
                }

                $snapshot = $position->auditSnapshot();

                $position->delete();

                $this->audit->record($actor, AuditAction::DELETE, $position, old: $snapshot);
            });
        } catch (QueryException $e) {
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['position' => 'Jabatan masih dipakai karyawan sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
