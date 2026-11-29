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

final class UpdateHoliday
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  hasil validated()
     */
    public function execute(User $actor, Holiday $holiday, array $data): Holiday
    {
        try {
            return DB::transaction(function () use ($actor, $holiday, $data) {
                $before = $holiday->auditSnapshot();

                $holiday->fill(Arr::only($data, ['holiday_date', 'name']));

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
                if (! $holiday->isDirty()) {
                    return $holiday;
                }

                $holiday->save();

                $after = $holiday->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $holiday, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $holiday;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['holiday_date' => 'Tanggal ini sudah terdaftar sebagai hari libur.']);
        }
    }
}
