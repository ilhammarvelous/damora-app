<?php

namespace App\Actions\Locations;

use App\Enums\AuditAction;
use App\Models\Location;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateLocation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): Location
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $location = new Location();
                $location->fill(Location::attributesFromInput($data));
                $location->forceFill([
                    'company_id' => $actor->company_id, // selalu dari pengguna yang login
                    'is_active' => true,
                ])->save();

                $this->audit->record($actor, AuditAction::CREATE, $location, new: $location->auditSnapshot());

                return $location;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama kantor sudah dipakai di perusahaan Anda.']);
        }
    }
}
