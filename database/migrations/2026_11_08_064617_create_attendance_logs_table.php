<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
        public function up(): void
    {
        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('idempotency_key')->unique(); // mencegah absen ganda saat sinyal lambat
            $table->foreignId('attendance_day_id')->constrained('attendance_days')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('log_type', 10);   // masuk | pulang
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('occurred_at', 6)->useCurrent();     // waktu resmi kejadian
            $table->timestampTz('device_time', 6)->nullable();       // hanya pembanding
            // kosong untuk absen manual; wajib untuk absen mobile
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->decimal('gps_accuracy_m', 7, 2)->nullable();
            // kosong untuk kantor Fleksibel dan absen manual
            $table->decimal('distance_m', 9, 2)->nullable();
            $table->integer('geofence_radius_m')->nullable();
            $table->boolean('within_geofence')->nullable();
            $table->foreignId('photo_file_id')->nullable()->unique()->constrained('files')->restrictOnDelete();
            $table->foreignId('exception_id')->nullable()->constrained('attendance_exceptions')->restrictOnDelete();
            $table->string('device_info', 255)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('exception_id');
            $table->index('location_id');
            $table->index('recorded_by');
            $table->index(['employee_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_type_chk CHECK (log_type IN ('masuk', 'pulang'))");
        // DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_coords_chk CHECK (
        //     (latitude IS NULL) = (longitude IS NULL)
        //     AND (latitude IS NULL OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))
        //     AND (source <> 'mobile' OR latitude IS NOT NULL)
        // )");
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_coords_chk CHECK (
            (latitude IS NULL) = (longitude IS NULL)
            AND (latitude IS NULL OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))
        )");
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_geo_chk CHECK ((distance_m IS NULL OR distance_m >= 0) AND (geofence_radius_m IS NULL OR geofence_radius_m > 0) AND (gps_accuracy_m IS NULL OR gps_accuracy_m >= 0))");
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_geofence_pair_chk CHECK ((distance_m IS NULL) = (geofence_radius_m IS NULL) AND (distance_m IS NULL) = (within_geofence IS NULL))");
        // satu jenis absen per hari
        DB::statement('CREATE UNIQUE INDEX attendance_logs_no_duplicate_idx ON attendance_logs (attendance_day_id, log_type)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_logs');
    }
};
