<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_schedule_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_schedule_id');
            $table->string('schedule_type', 6);
            $table->smallInteger('day_of_week');           // office: 1 (Senin) sampai 7 (Minggu); shift: 0
            $table->boolean('is_active')->default(true);
            $table->smallInteger('check_in_open_minutes')->default(30);  // batas awal presensi
            $table->time('start_time');
            $table->smallInteger('late_tolerance_minutes')->default(5);  // batas akhir presensi
            $table->time('end_time');
            $table->time('break_start_time')->nullable();
            $table->time('break_end_time')->nullable();
            $table->boolean('crosses_midnight')->default(false);        // dihitung server
            $table->integer('work_minutes');                             // dihitung server
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['work_schedule_id', 'day_of_week']);

            // tipe harus sama dengan tipe jam kerjanya, dijaga basis data
            $table->foreign(['work_schedule_id', 'schedule_type'])
                ->references(['id', 'type'])->on('work_schedules')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE work_schedule_days ADD CONSTRAINT work_schedule_days_day_chk CHECK (
            (schedule_type = 'office' AND day_of_week BETWEEN 1 AND 7) OR (schedule_type = 'shift' AND day_of_week = 0)
        )");
        DB::statement("ALTER TABLE work_schedule_days ADD CONSTRAINT work_schedule_days_minutes_chk CHECK (
            check_in_open_minutes BETWEEN 0 AND 240 AND late_tolerance_minutes BETWEEN 0 AND 120 AND work_minutes > 0
        )");
        DB::statement("ALTER TABLE work_schedule_days ADD CONSTRAINT work_schedule_days_break_chk CHECK ((break_start_time IS NULL) = (break_end_time IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_days');
    }
};
