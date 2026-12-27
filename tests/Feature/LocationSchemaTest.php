<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LocationSchemaTest extends TestCase
{
    use CreatesLocations;
    use CreatesTenants;
    use RefreshDatabase;

    // Basis data harus menolak; transaksi bersarang (savepoint) menjaga pengujian tetap berjalan
    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Basis data seharusnya menolak data ini.');
    }

    public function test_location_mode_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');
        $insert = fn (array $o, $c = null) => DB::table('locations')->insert(array_merge([
            'company_id' => ($c ?? $company)->id, 'name' => 'Kantor', 'gps_mode' => 'atur_lokasi',
            'landmark' => null, 'address' => null, 'latitude' => -7.25, 'longitude' => 112.75, 'radius_m' => 50,
        ], $o));
        $flexible = ['gps_mode' => 'fleksibel', 'latitude' => null, 'longitude' => null, 'radius_m' => null];

        $insert([]);

        $this->assertRejected(fn () => $insert(['name' => 'KANTOR']));                                       // nama kembar tanpa memandang huruf besar kecil
        $insert(['name' => 'KANTOR'], $other);                                                              // perusahaan lain boleh
        $insert(['name' => 'WFH'] + $flexible);                                                             // Fleksibel kosong semuanya
        $this->assertRejected(fn () => $insert(['name' => 'A'] + $flexible + ['address' => 'Jl. X']));      // Fleksibel tidak boleh beralamat
        $this->assertRejected(fn () => $insert(['name' => 'B'] + $flexible + ['landmark' => 'Dekat X']));
        $this->assertRejected(fn () => $insert(['name' => 'C', 'gps_mode' => 'fleksibel']));               // Fleksibel tidak boleh bertitik
        $this->assertRejected(fn () => $insert(['name' => 'D', 'radius_m' => null]));                      // Atur Lokasi wajib radius
        $this->assertRejected(fn () => $insert(['name' => 'E', 'latitude' => null, 'longitude' => null])); // Atur Lokasi wajib titik
        $this->assertRejected(fn () => $insert(['name' => 'F', 'radius_m' => 0]));
        $this->assertRejected(fn () => $insert(['name' => 'G', 'latitude' => 120]));
        $this->assertRejected(fn () => $insert(['name' => 'H', 'gps_mode' => 'bebas']));

        $this->assertSame(3, DB::table('locations')->count());
    }

    public function test_location_employee_pair_is_unique(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);
        $loc = $this->insertLocation($company);
        $second = $this->insertLocation($company, 'Kedua');

        $this->placeEmployee($company, $loc, $employee, $owner->id);
        $this->placeEmployee($company, $second, $employee, $owner->id); // kantor lain boleh

        $this->assertRejected(fn () => $this->placeEmployee($company, $loc, $employee, $owner->id));
        $this->assertSame(2, DB::table('location_employees')->count());
    }

    public function test_attendance_log_geofence_columns_go_together(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);
        $flexible = $this->insertLocation($company, 'WFH', 'fleksibel');
        $fixed = $this->insertLocation($company, 'Kantor');

        $log = function (int $location, array $geo, string $date) use ($company, $employee, $owner) {
            $dayId = DB::table('attendance_days')->insertGetId([
                'company_id' => $company->id, 'employee_id' => $employee, 'work_date' => $date, 'status' => 'tepat_waktu', 'late_minutes' => 0,
            ]);

            return DB::table('attendance_logs')->insert([
                'idempotency_key' => (string) Str::uuid(), 'attendance_day_id' => $dayId, 'employee_id' => $employee,
                'log_type' => 'masuk', 'location_id' => $location, 'recorded_by' => $owner->id,
                'latitude' => -7.25, 'longitude' => 112.75,
            ] + $geo);
        };

        $log($flexible, ['distance_m' => null, 'geofence_radius_m' => null, 'within_geofence' => null], '2026-03-02'); // kantor Fleksibel
        $log($fixed, ['distance_m' => 10, 'geofence_radius_m' => 50, 'within_geofence' => true], '2026-03-03');       // kantor bertitik

        $this->assertRejected(fn () => $log($fixed, ['distance_m' => 10, 'geofence_radius_m' => null, 'within_geofence' => true], '2026-03-04'));
        $this->assertRejected(fn () => $log($fixed, ['distance_m' => null, 'geofence_radius_m' => 50, 'within_geofence' => null], '2026-03-05'));
        $this->assertRejected(fn () => $log($fixed, ['distance_m' => 10, 'geofence_radius_m' => 0, 'within_geofence' => true], '2026-03-06'));

        $this->assertSame(2, DB::table('attendance_logs')->count());
    }
}
