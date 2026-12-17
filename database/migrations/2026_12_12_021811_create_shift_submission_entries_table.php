<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('shift_submission_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_submission_id')->constrained('shift_submissions')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('work_date');
            $table->unsignedBigInteger('work_schedule_id')->nullable();
            $table->unique(['shift_submission_id', 'employee_id', 'work_date']);
            $table->index('employee_id');
            $table->index('work_schedule_id');
            $table->foreign('work_schedule_id')->references('id')->on('work_schedules')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shift_submission_entries');
    }
};
