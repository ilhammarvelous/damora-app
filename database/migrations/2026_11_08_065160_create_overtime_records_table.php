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
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('overtime_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->integer('duration_minutes');
            $table->text('reason');
            $table->foreignId('attachment_file_id')->nullable()->unique()->constrained('files')->restrictOnDelete();
            $table->string('status', 10)->default('menunggu');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('payroll_item_id')->nullable()->constrained('payroll_items')->restrictOnDelete();
            $table->foreignId('attendance_day_id')->nullable()->unique()->constrained('attendance_days')->restrictOnDelete(); // lembur yang dicatat lewat form kehadiran
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index(['company_id', 'status', 'starts_at']);
            $table->index(['employee_id', 'starts_at']);
            $table->index('requested_by');
            $table->index('decided_by');
            $table->index('payroll_item_id');
        });

        DB::statement("ALTER TABLE overtime_records ADD CONSTRAINT overtime_records_status_chk CHECK (status IN ('menunggu', 'disetujui', 'ditolak'))");
        DB::statement("ALTER TABLE overtime_records ADD CONSTRAINT overtime_records_span_chk CHECK (ends_at > starts_at)");
        // durasi harus sama dengan selisih waktunya, dan tidak lebih dari 24 jam
        DB::statement("ALTER TABLE overtime_records ADD CONSTRAINT overtime_records_duration_chk CHECK (
            duration_minutes > 0 AND duration_minutes <= 1440
            AND duration_minutes = ROUND(EXTRACT(EPOCH FROM (ends_at - starts_at)) / 60)
        )");
        // menunggu: belum ada pemutus; sudah diputuskan: pemutus dan waktunya wajib ada
        DB::statement("ALTER TABLE overtime_records ADD CONSTRAINT overtime_records_decision_chk CHECK (
            (status = 'menunggu' AND decided_by IS NULL AND decided_at IS NULL)
            OR (status <> 'menunggu' AND decided_by IS NOT NULL AND decided_at IS NOT NULL)
        )");
        // hanya lembur yang disetujui yang bisa masuk perhitungan gaji
        DB::statement("ALTER TABLE overtime_records ADD CONSTRAINT overtime_records_payroll_chk CHECK (payroll_item_id IS NULL OR status = 'disetujui')");
        // satu karyawan tidak punya dua lembur yang bertumpuk selama masih menunggu atau disetujui
        DB::statement("ALTER TABLE overtime_records ADD CONSTRAINT overtime_records_no_overlap EXCLUDE USING gist (employee_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status IN ('menunggu', 'disetujui'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('overtime_records');
    }
};
