<?php

namespace Tests\Concerns;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CreatesLocations
{
    protected function insertLocation(Company $company, string $name = 'Kantor Pusat', string $mode = 'atur_lokasi', bool $active = true): int
    {
        $flexible = $mode === 'fleksibel';

        return DB::table('locations')->insertGetId([
            'company_id' => $company->id,
            'name' => $name,
            'gps_mode' => $mode,
            'landmark' => $flexible ? null : 'Depan Toko',
            'address' => $flexible ? null : 'Jl. Contoh 1',
            'latitude' => $flexible ? null : -7.257472,
            'longitude' => $flexible ? null : 112.752088,
            'radius_m' => $flexible ? null : 50,
            'is_active' => $active,
        ]);
    }

    protected function placeEmployee(Company $company, int $locationId, int $employeeId, int $creatorId): void
    {
        DB::table('location_employees')->insert([
            'location_id' => $locationId, 'employee_id' => $employeeId,
            'company_id' => $company->id, 'created_by' => $creatorId,
        ]);
    }

    // Log absensi mulai_lembur (tidak butuh foto) beserta hari absensinya
        // Catatan masuk beserta hari absensinya (tanpa foto dan, untuk kantor Fleksibel, tanpa jarak)
    protected function insertAttendanceLog(Company $company, int $employeeId, int $locationId, bool $flexible = false, string $date = '2026-03-02'): int
    {
        $dayId = DB::table('attendance_days')->insertGetId([
            'company_id' => $company->id, 'employee_id' => $employeeId,
            'work_date' => $date, 'status' => 'tepat_waktu', 'late_minutes' => 0,
        ]);

        return DB::table('attendance_logs')->insertGetId([
            'idempotency_key' => (string) Str::uuid(),
            'attendance_day_id' => $dayId,
            'employee_id' => $employeeId,
            'log_type' => 'masuk',
            'location_id' => $locationId,
            'recorded_by' => DB::table('users')->where('company_id', $company->id)->value('id'),
            'latitude' => -7.25,
            'longitude' => 112.75,
            'distance_m' => $flexible ? null : 10,
            'geofence_radius_m' => $flexible ? null : 50,
            'within_geofence' => $flexible ? null : true,
        ]);
    }
}
