<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentEmployeeStatus;
use App\Enums\AuditAction;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentStaffing;
use App\Services\AuditLogger;
use App\Support\CompanyTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateAssignment
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AssignmentStaffing $staffing,
    ) {}

    /**
     * Judul, deskripsi, alamat, dan daftar sales boleh diubah selama penugasan belum berakhir.
     * Titik lokasi, radius, dan waktu dikunci bila sudah ada sales yang absen di sana.
     *
     * @param  array<string, mixed>  $data  hasil validated()
     * @return array{assignment: Assignment, conflicts: list<array<string, mixed>>}
     */
    public function execute(User $actor, Assignment $assignment, array $data): array
    {
        $companyId = (int) $actor->company_id;
        $timezone = $actor->company->timezone;

        $start = CompanyTime::parse((string) $data['start_at'], $timezone)?->utc();
        $end = CompanyTime::parse((string) $data['end_at'], $timezone)?->utc();

        if ($start === null || $end === null) {
            throw ValidationException::withMessages(['start_at' => 'Waktu mulai atau selesai tidak valid.']);
        }

        try {
            return DB::transaction(function () use ($actor, $assignment, $data, $companyId, $timezone, $start, $end) {
                // Kunci baris agar dua perubahan bersamaan tidak saling menimpa
                $assignment = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
                $now = now();

                if (! $assignment->canBeChanged($now)) {
                    throw ValidationException::withMessages([
                        'assignment' => 'Penugasan yang sudah selesai, berakhir, atau dibatalkan tidak bisa diubah.',
                    ]);
                }

                $attended = $this->staffing->attendedEmployeeIds($assignment->id);

                $latitude = number_format((float) $data['latitude'], 6, '.', '');
                $longitude = number_format((float) $data['longitude'], 6, '.', '');
                $placeChanged = $latitude !== (string) $assignment->latitude
                    || $longitude !== (string) $assignment->longitude
                    || (int) $data['radius_m'] !== (int) $assignment->radius_m;
                $startChanged = ! $start->equalTo($assignment->start_at);
                $windowChanged = $startChanged || ! $end->equalTo($assignment->end_at);

                if ($attended !== [] && ($placeChanged || $windowChanged)) {
                    throw ValidationException::withMessages([
                        'latitude' => 'Titik lokasi, radius, dan waktu dikunci karena sudah ada sales yang absen di penugasan ini. Anda masih bisa mengubah judul, deskripsi, alamat, dan daftar sales.',
                    ]);
                }

                if ($windowChanged) {
                    if ($startChanged && $start->setTimezone($timezone)->toDateString() < CompanyTime::today($timezone)) {
                        throw ValidationException::withMessages(['start_at' => 'Tanggal mulai tidak boleh sebelum hari ini.']);
                    }

                    if ($end->lte($now)) {
                        throw ValidationException::withMessages(['end_at' => 'Waktu selesai harus di masa depan.']);
                    }
                }

                // Perubahan daftar sales
                $requested = collect($data['employee_ids'])->map(fn ($id) => (int) $id)->unique()->values();
                $current = DB::table('assignment_employees')
                    ->where('assignment_id', $assignment->id)
                    ->lockForUpdate()
                    ->pluck('employee_id')
                    ->map(fn ($id) => (int) $id);

                $toAdd = $requested->diff($current)->values();
                $toRemove = $current->diff($requested)->values();

                $blocked = $toRemove->intersect($attended)->values();
                if ($blocked->isNotEmpty()) {
                    $names = DB::table('employees')->whereIn('id', $blocked->all())->orderBy('full_name')->pluck('full_name')->implode(', ');

                    throw ValidationException::withMessages([
                        'employee_ids' => "Sales yang sudah absen di penugasan ini tidak bisa dikeluarkan: {$names}.",
                    ]);
                }

                $added = $toAdd->isEmpty() ? collect() : $this->staffing->eligible($companyId, $toAdd->all());

                // Perubahan data penugasan
                $before = $assignment->auditSnapshot();

                $assignment->fill(Arr::only($data, ['title', 'description', 'address']));
                $assignment->forceFill([
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'radius_m' => (int) $data['radius_m'],
                    'start_at' => $start,
                    'end_at' => $end,
                ]);

                if ($assignment->isDirty()) {
                    $assignment->save();
                }

                $after = $assignment->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                if ($toRemove->isNotEmpty()) {
                    DB::table('assignment_employees')
                        ->where('assignment_id', $assignment->id)
                        ->whereIn('employee_id', $toRemove->all())
                        ->delete();
                }

                if ($added->isNotEmpty()) {
                    $stamp = now();

                    DB::table('assignment_employees')->insert(
                        $added->keys()->map(fn (int $id) => [
                            'assignment_id' => $assignment->id,
                            'employee_id' => $id,
                            'status' => AssignmentEmployeeStatus::ASSIGNED->value,
                            'created_at' => $stamp,
                            'updated_at' => $stamp,
                        ])->all(),
                    );
                }

                // Tidak ada yang berubah: tidak perlu mencatat audit
                if ($changed !== [] || $toAdd->isNotEmpty() || $toRemove->isNotEmpty()) {
                    $newValues = Arr::only($after, $changed);
                    if ($toAdd->isNotEmpty()) {
                        $newValues['added_employee_ids'] = $toAdd->all();
                    }
                    if ($toRemove->isNotEmpty()) {
                        $newValues['removed_employee_ids'] = $toRemove->all();
                    }

                    $this->audit->record($actor, AuditAction::UPDATE, $assignment, Arr::only($before, $changed), $newValues);
                }

                // Peringatan tabrakan: seluruh sales bila waktu berubah, selain itu hanya sales baru
                $checkIds = $windowChanged ? $requested->all() : $toAdd->all();

                return [
                    'assignment' => $assignment,
                    'conflicts' => $this->staffing->conflicts($companyId, $checkIds, $start, $end, $assignment->id),
                ];
            });
        } catch (QueryException $e) {
            // Pengaman terakhir: absensi tercatat tepat saat sales dikeluarkan (kunci tamu komposit di attendance_logs)
            if ($e->getCode() === self::SQLSTATE_FOREIGN_KEY_VIOLATION) {
                throw ValidationException::withMessages([
                    'employee_ids' => 'Sales yang sudah punya absensi di penugasan ini tidak bisa dikeluarkan.',
                ]);
            }

            throw $e;
        }
    }
}
