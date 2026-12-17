<?php

namespace App\Actions\Locations;

use App\Enums\AuditAction;
use App\Models\Location;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateLocation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Riwayat absensi aman walau titik atau mode berubah: setiap log menyimpan salinan koordinat dan radiusnya sendiri.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, Location $location, array $data): Location
    {
        try {
            return DB::transaction(function () use ($actor, $location, $data) {
                $before = $location->auditSnapshot();

                $location->fill(Location::attributesFromInput($data));

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $location->isDirty()) {
                    return $location;
                }

                $location->save();

                $after = $location->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $location, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $location;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama kantor sudah dipakai di perusahaan Anda.']);
        }
    }
}
