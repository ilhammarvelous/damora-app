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
        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('type', 6)->default('office');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['company_id', 'id']); // kunci tamu komposit dari employees dan tabel jadwal
            $table->unique(['id', 'type']);       // kunci tamu dari work_schedule_days
        });

        DB::statement("ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_type_chk CHECK (type IN ('office', 'shift'))");
        DB::statement('CREATE UNIQUE INDEX work_schedules_company_name_unique ON work_schedules (company_id, lower(name))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_schedules');
    }
};
