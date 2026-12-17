<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AttendanceLogSchemaTest extends TestCase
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

    public function test_face_assignment_and_context_columns_are_gone(): void
    {
        foreach (['face_score', 'face_threshold', 'face_reference_file_id', 'face_model_version', 'liveness_method', 'liveness_passed', 'assignment_id', 'context', 'scope_key'] as $column) {
            $this->assertFalse(Schema::hasColumn('attendance_logs', $column), $column);
        }

        foreach (['location_id', 'photo_file_id', 'distance_m', 'geofence_radius_m', 'within_geofence'] as $column) {
            $this->assertTrue(Schema::hasColumn('attendance_logs', $column), $column);
        }
    }

    public function test_attendance_log_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);
        $location = $this->insertLocation($company);

        $n = 0;
        $insert = function (array $override = []) use (&$n, $company, $employee, $location) {
            $dayId = $override['attendance_day_id'] ?? DB::table('attendance_days')->insertGetId([
                'company_id' => $company->id, 'employee_id' => $employee, 'work_date' => now()->addDays(++$n)->toDateString(),
                'status' => 'tepat_waktu', 'late_minutes' => 0,
            ]);
            unset($override['attendance_day_id']);

            return DB::table('attendance_logs')->insert(array_merge([
                'idempotency_key' => (string) Str::uuid(), 'attendance_day_id' => $dayId, 'employee_id' => $employee,
                'log_type' => 'mulai_lembur', 'location_id' => $location, 'latitude' => -7.25, 'longitude' => 112.75,
            ], $override));
        };

        $insert();
        $firstDay = (int) DB::table('attendance_days')->value('id');

        $this->assertRejected(fn () => $insert(['attendance_day_id' => $firstDay]));         // jenis absen yang sama di hari yang sama
        $this->assertRejected(fn () => $insert(['log_type' => 'masuk']));                    // masuk wajib berfoto
        $this->assertRejected(fn () => $insert(['log_type' => 'terbang']));
        $this->assertRejected(fn () => $insert(['location_id' => null]));                    // kantor wajib
        $this->assertRejected(fn () => $insert(['latitude' => 120]));
        $this->assertRejected(fn () => $insert(['longitude' => 200]));
        $this->assertRejected(fn () => $insert(['distance_m' => -1, 'geofence_radius_m' => 50, 'within_geofence' => true]));
        $this->assertRejected(fn () => $insert(['distance_m' => 10, 'geofence_radius_m' => null, 'within_geofence' => true]));
        $this->assertRejected(fn () => $insert(['gps_accuracy_m' => -5]));

        $this->assertSame(1, DB::table('attendance_logs')->count());
    }
}
