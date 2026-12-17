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
        Schema::create('shift_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->smallInteger('manpower');
            $table->string('status', 10)->default('menunggu');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index(['company_id', 'status']);
            $table->index('location_id');
            $table->index('submitted_by');
            $table->index('decided_by');
        });

        DB::statement("ALTER TABLE shift_submissions ADD CONSTRAINT shift_submissions_status_chk CHECK (status IN ('menunggu', 'disetujui', 'ditolak'))");
        DB::statement("ALTER TABLE shift_submissions ADD CONSTRAINT shift_submissions_dates_chk CHECK (end_date >= start_date AND manpower > 0)");
        DB::statement("ALTER TABLE shift_submissions ADD CONSTRAINT shift_submissions_decision_chk CHECK (status = 'menunggu' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shift_submissions');
    }
};
