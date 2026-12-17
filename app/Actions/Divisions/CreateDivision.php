<?php

namespace App\Actions\Divisions;

use App\Enums\AuditAction;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateDivision
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): Division
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $division = new Division();
                $division->fill($data);
                $division->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $division, new: $division->auditSnapshot());

                return $division;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama divisi sudah dipakai di perusahaan Anda.']);
        }
    }
}
