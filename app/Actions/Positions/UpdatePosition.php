<?php

namespace App\Actions\Positions;

use App\Enums\AuditAction;
use App\Models\Position;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdatePosition
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, Position $position, array $data): Position
    {
        try {
            return DB::transaction(function () use ($actor, $position, $data) {
                $before = $position->auditSnapshot();

                $position->fill($data);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $position->isDirty()) {
                    return $position;
                }

                $position->save();

                $after = $position->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $position, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $position;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jabatan sudah dipakai di perusahaan Anda.']);
        }
    }
}
