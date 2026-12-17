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
            $table->string('log_type', 32);
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->timestampTz('server_time', 6)->useCurrent();
            $table->timestampTz('device_time', 6)->nullable(); // hanya pembanding, bukan waktu resmi
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->decimal('gps_accuracy_m', 7, 2)->nullable();
            // kosong untuk kantor Fleksibel (tanpa titik dan radius)
            $table->decimal('distance_m', 9, 2)->nullable();
            $table->integer('geofence_radius_m')->nullable();
            $table->boolean('within_geofence')->nullable();
            $table->foreignId('photo_file_id')->nullable()->constrained('files')->restrictOnDelete(); // bukti foto, tanpa pencocokan wajah
            $table->foreignId('exception_id')->nullable()->constrained('attendance_exceptions')->restrictOnDelete();
            $table->string('device_info', 255)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('photo_file_id');
            $table->index('exception_id');
            $table->index('location_id');
            $table->index(['employee_id', 'server_time']);
        });

        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_type_chk CHECK (log_type IN ('masuk', 'mulai_istirahat', 'selesai_istirahat', 'pulang', 'mulai_lembur'))");
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_photo_chk CHECK (log_type = 'mulai_lembur' OR photo_file_id IS NOT NULL)");
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_coords_chk CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)");
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_geo_chk CHECK ((distance_m IS NULL OR distance_m >= 0) AND (geofence_radius_m IS NULL OR geofence_radius_m > 0) AND (gps_accuracy_m IS NULL OR gps_accuracy_m >= 0))");
        // jarak, radius, dan hasil geofence terisi bersamaan atau kosong bersamaan
        DB::statement("ALTER TABLE attendance_logs ADD CONSTRAINT attendance_logs_geofence_pair_chk CHECK ((distance_m IS NULL) = (geofence_radius_m IS NULL) AND (distance_m IS NULL) = (within_geofence IS NULL))");
        // mencegah absensi ganda: satu jenis absen per hari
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
