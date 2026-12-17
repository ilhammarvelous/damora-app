<?php

namespace App\Actions\Locations;

use App\Enums\AuditAction;
use App\Models\Location;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteLocation
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Location $location): void
    {
        try {
            DB::transaction(function () use ($actor, $location) {
                DB::table('locations')->where('id', $location->id)->lockForUpdate()->first();

                if (DB::table('location_employees')->where('location_id', $location->id)->exists()) {
                    throw ValidationException::withMessages([
                        'location' => 'Kantor masih memiliki karyawan yang ditempatkan. Keluarkan semua karyawan terlebih dahulu.',
                    ]);
                }

                if ($location->attendanceLogs()->exists() || $location->attendanceExceptions()->exists()) {
                    throw ValidationException::withMessages([
                        'location' => 'Kantor sudah pernah dipakai absensi sehingga riwayatnya harus tetap ada. Cukup nonaktifkan kantor ini.',
                    ]);
                }

                $snapshot = $location->auditSnapshot();

                $location->delete();

                $this->audit->record($actor, AuditAction::DELETE, $location, old: $snapshot);
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila data baru terhubung ke kantor ini tepat saat dihapus
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['location' => 'Kantor masih dipakai data lain sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
