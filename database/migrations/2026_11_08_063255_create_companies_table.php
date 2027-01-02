<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('timezone', 40)->default('Asia/Jakarta');
            $table->integer('initial_geofence_radius_m')->default(50);
            $table->string('status', 12)->default('aktif');
            $table->smallInteger('annual_leave_days')->default(12);                     // hak cuti per tahun kalender
            $table->decimal('monthly_izin_quota_days', 4, 1)->nullable()->default(3);   // kosong = tanpa batas
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_status_chk CHECK (status IN ('aktif', 'ditangguhkan'))");
        DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_radius_chk CHECK (initial_geofence_radius_m > 0)");
        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_leave_settings_chk CHECK (annual_leave_days BETWEEN 0 AND 365 AND (monthly_izin_quota_days IS NULL OR monthly_izin_quota_days BETWEEN 0 AND 31))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
