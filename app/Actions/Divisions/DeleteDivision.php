<?php

namespace App\Actions\Divisions;

use App\Enums\AuditAction;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteDivision
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Division $division): void
    {
        try {
            DB::transaction(function () use ($actor, $division) {
                DB::table('divisions')->where('id', $division->id)->lockForUpdate()->first();

                $reason = $division->deleteBlockedReason();

                if ($reason !== null) {
                    throw ValidationException::withMessages(['division' => $reason]);
                }

                $snapshot = $division->auditSnapshot();

                $division->delete();

                $this->audit->record($actor, AuditAction::DELETE, $division, old: $snapshot);
            });
        } catch (QueryException $e) {
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['division' => 'Divisi masih dipakai karyawan sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
