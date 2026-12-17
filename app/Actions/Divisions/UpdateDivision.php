<?php

namespace App\Actions\Divisions;

use App\Enums\AuditAction;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateDivision
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, Division $division, array $data): Division
    {
        try {
            return DB::transaction(function () use ($actor, $division, $data) {
                $before = $division->auditSnapshot();

                $division->fill($data);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $division->isDirty()) {
                    return $division;
                }

                $division->save();

                $after = $division->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $division, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $division;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama divisi sudah dipakai di perusahaan Anda.']);
        }
    }
}
