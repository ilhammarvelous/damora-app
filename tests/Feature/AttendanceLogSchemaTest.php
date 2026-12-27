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

    public function test_obsolete_columns_are_gone_and_device_columns_exist(): void
    {
        foreach (['face_score', 'face_threshold', 'face_reference_file_id', 'face_model_version', 'liveness_method', 'liveness_passed', 'assignment_id', 'context', 'scope_key', 'server_time', 'source', 'via_website'] as $column) {
            $this->assertFalse(Schema::hasColumn('attendance_logs', $column), $column);
        }

        foreach (['recorded_by', 'occurred_at', 'location_id', 'photo_file_id', 'distance_m', 'device_info', 'ip_address'] as $column) {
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
        $insert = function (array $override = []) use (&$n, $company, $employee, $location, $owner) {
            $dayId = $override['attendance_day_id'] ?? DB::table('attendance_days')->insertGetId([
                'company_id' => $company->id, 'employee_id' => $employee, 'work_date' => now()->addDays(++$n)->toDateString(),
                'status' => 'tepat_waktu', 'late_minutes' => 0,
            ]);
            unset($override['attendance_day_id']);

            return DB::table('attendance_logs')->insert(array_merge([
                'idempotency_key' => (string) Str::uuid(), 'attendance_day_id' => $dayId, 'employee_id' => $employee,
                'log_type' => 'masuk', 'location_id' => $location, 'recorded_by' => $owner->id,
            ], $override));
        };

        $insert();                                                                                                          // catatan owner: tanpa koordinat dan foto
        $insert(['device_info' => 'DamoraMobile/1.0 (Android 14; Pixel 7)', 'latitude' => -7.25, 'longitude' => 112.75]);   // catatan dari mobile
        $firstDay = (int) DB::table('attendance_days')->value('id');

        $this->assertRejected(fn () => $insert(['attendance_day_id' => $firstDay]));         // jenis absen yang sama di hari yang sama
        $insert(['attendance_day_id' => $firstDay, 'log_type' => 'pulang']);                 // jenis lain di hari yang sama boleh
        $this->assertRejected(fn () => $insert(['log_type' => 'mulai_lembur']));
        $this->assertRejected(fn () => $insert(['latitude' => -7.25]));                      // koordinat setengah terisi
        $this->assertRejected(fn () => $insert(['location_id' => null]));
        $this->assertRejected(fn () => $insert(['latitude' => 120, 'longitude' => 112.75]));
        $this->assertRejected(fn () => $insert(['distance_m' => -1, 'geofence_radius_m' => 50, 'within_geofence' => true]));
        $this->assertRejected(fn () => $insert(['distance_m' => 10, 'geofence_radius_m' => null, 'within_geofence' => true]));
        $this->assertRejected(fn () => $insert(['gps_accuracy_m' => -5]));

        $this->assertSame(3, DB::table('attendance_logs')->count());
    }
}
