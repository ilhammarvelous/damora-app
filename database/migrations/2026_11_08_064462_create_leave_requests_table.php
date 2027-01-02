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

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('kind', 5);                                                   // cuti | izin
            $table->foreignId('leave_type_id')->nullable()->constrained('leave_types')->restrictOnDelete(); // hanya cuti
            $table->string('absence_label', 100);                                        // cuti: salinan nama jenis; izin: ketikan bebas
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('total_days', 4, 1);
            $table->text('reason')->nullable();                                          // catatan
            $table->foreignId('attachment_file_id')->nullable()->unique()->constrained('files')->restrictOnDelete();
            $table->string('status', 12)->default('menunggu');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index(['employee_id', 'start_date']);
            $table->index(['company_id', 'status', 'created_at']);
            $table->index('leave_type_id');
            $table->index('requested_by');
            $table->index('decided_by');
        });

        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_kind_chk CHECK (kind IN ('cuti', 'izin'))");
        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_kind_type_chk CHECK ((kind = 'cuti') = (leave_type_id IS NOT NULL))");
        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_status_chk CHECK (status IN ('menunggu', 'disetujui', 'ditolak', 'dibatalkan'))");
        DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_dates_chk CHECK (end_date >= start_date)');
        DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_days_chk CHECK (total_days > 0)');
        // menunggu: belum ada pemutus; disetujui atau ditolak: pemutus dan waktunya wajib ada
        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_decision_chk CHECK (
            (status = 'menunggu' AND decided_by IS NULL AND decided_at IS NULL)
            OR (status IN ('disetujui', 'ditolak') AND decided_by IS NOT NULL AND decided_at IS NOT NULL)
            OR status = 'dibatalkan'
        )");
        // satu karyawan tidak punya dua pengajuan aktif yang tanggalnya bertumpuk
        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_no_overlap EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (status IN ('menunggu', 'disetujui'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
