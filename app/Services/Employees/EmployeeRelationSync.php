<?php

namespace App\Services\Employees;

use App\Enums\EmergencyRelationship;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeRelationSync
{
    /**
     * Kantor harus milik perusahaan ini. Kantor nonaktif tidak bisa ditambahkan baru,
     * tetapi yang sudah menjadi penempatan karyawan ($keep) boleh tetap.
     *
     * @param  list<int|string>  $ids
     * @param  list<int>  $keep
     *
     * @throws ValidationException
     */
    public function assertLocations(int $companyId, array $ids, array $keep = []): void
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->values();
        $locations = Location::query()->where('company_id', $companyId)->whereIn('id', $ids)->get()->keyBy('id');

        if ($locations->count() !== $ids->count()) {
            throw ValidationException::withMessages(['location_ids' => 'Ada kantor yang tidak ditemukan.']);
        }

        $inactive = $locations->filter(fn (Location $l) => ! $l->is_active && ! in_array((int) $l->id, $keep, true));
        if ($inactive->isNotEmpty()) {
            throw ValidationException::withMessages([
                'location_ids' => 'Kantor nonaktif tidak bisa dipilih: '.$inactive->pluck('name')->take(3)->implode(', ').'.',
            ]);
        }
    }

    /** @throws ValidationException */
    public function assertWorkSchedule(int $companyId, mixed $newId, ?int $currentId = null): void
    {
        if ($newId === null || (int) $newId === (int) $currentId) {
            return;
        }

        $schedule = WorkSchedule::query()->where('company_id', $companyId)->find((int) $newId);

        if ($schedule === null || ! $schedule->is_active) {
            throw ValidationException::withMessages(['work_schedule_id' => 'Jam kerja tidak ditemukan atau tidak aktif.']);
        }
    }

    /** @param  list<int|string>  $ids */
    public function syncLocations(User $actor, Employee $employee, array $ids): void
    {
        $target = collect($ids)->map(fn ($id) => (int) $id)->unique()->values();
        $current = collect($employee->locationIds());

        $toRemove = $current->diff($target)->values();
        $toAdd = $target->diff($current)->values();

        if ($toRemove->isNotEmpty()) {
            DB::table('location_employees')->where('employee_id', $employee->id)->whereIn('location_id', $toRemove->all())->delete();
        }

        if ($toAdd->isNotEmpty()) {
            $now = now();

            DB::table('location_employees')->insert($toAdd->map(fn (int $id) => [
                'location_id' => $id,
                'employee_id' => $employee->id,
                'company_id' => $employee->company_id,
                'created_by' => $actor->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }

    /**
     * Kontak darurat: hanya hubungan yang terisi nomornya yang disimpan.
     *
     * @param  array<string, mixed>|null  $contacts
     */
    public function syncEmergencyContacts(Employee $employee, ?array $contacts): void
    {
        $target = self::normalizeContacts($contacts);

        if ($target === $employee->emergencyContactMap()) {
            return;
        }

        DB::table('employee_emergency_contacts')->where('employee_id', $employee->id)->delete();

        if ($target === []) {
            return;
        }

        $now = now();

        DB::table('employee_emergency_contacts')->insert(collect($target)->map(fn (string $phone, string $relationship) => [
            'company_id' => $employee->company_id,
            'employee_id' => $employee->id,
            'relationship' => $relationship,
            'phone' => $phone,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all());
    }

    /**
     * @param  array<string, mixed>|null  $input
     * @return array<string, string> hubungan => nomor, urut sesuai enum
     */
    public static function normalizeContacts(?array $input): array
    {
        $out = [];

        foreach (EmergencyRelationship::cases() as $case) {
            $phone = trim((string) ($input[$case->value] ?? ''));

            if ($phone !== '') {
                $out[$case->value] = $phone;
            }
        }

        return $out;
    }
}
