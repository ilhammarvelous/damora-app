<?php

namespace App\Actions\Positions;

use App\Enums\AuditAction;
use App\Models\Position;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePosition
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): Position
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $position = new Position();
                $position->fill($data);
                $position->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $position, new: $position->auditSnapshot());

                return $position;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama jabatan sudah dipakai di perusahaan Anda.']);
        }
    }
}
