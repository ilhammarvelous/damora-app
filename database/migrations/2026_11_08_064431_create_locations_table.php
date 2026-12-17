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
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('gps_mode', 12)->default('atur_lokasi');
            $table->text('landmark')->nullable();
            $table->text('address')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->integer('radius_m')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index('company_id');
        });

        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_gps_mode_chk CHECK (gps_mode IN ('atur_lokasi', 'fleksibel'))");
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_radius_chk CHECK (radius_m IS NULL OR radius_m > 0)");
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_coords_chk CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)");
        // Atur Lokasi wajib punya titik dan radius; Fleksibel wajib kosong semuanya
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_mode_chk CHECK (
            (gps_mode = 'atur_lokasi' AND latitude IS NOT NULL AND longitude IS NOT NULL AND radius_m IS NOT NULL)
            OR (gps_mode = 'fleksibel' AND latitude IS NULL AND longitude IS NULL AND radius_m IS NULL AND address IS NULL AND landmark IS NULL)
        )");
        DB::statement('CREATE UNIQUE INDEX locations_company_name_unique ON locations (company_id, lower(name))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
