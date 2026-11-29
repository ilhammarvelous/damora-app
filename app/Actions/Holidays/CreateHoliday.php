<?php

namespace App\Actions\Holidays;

use App\Enums\AuditAction;
use App\Models\Holiday;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateHoliday
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, array $data): Holiday
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $holiday = new Holiday();
                $holiday->fill(Arr::only($data, ['holiday_date', 'name']));
                $holiday->forceFill(['company_id' => $actor->company_id])->save(); // selalu dari pengguna yang login

                $this->audit->record($actor, AuditAction::CREATE, $holiday, new: $holiday->auditSnapshot());

                return $holiday;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['holiday_date' => 'Tanggal ini sudah terdaftar sebagai hari libur.']);
        }
    }
}
