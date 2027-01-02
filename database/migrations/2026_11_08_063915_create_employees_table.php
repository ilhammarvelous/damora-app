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
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('photo_file_id')->nullable()->unique()->constrained('files')->restrictOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('division_id')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->unsignedBigInteger('employment_status_id')->nullable();
            $table->unsignedBigInteger('work_schedule_id')->nullable();
            $table->string('employee_code', 30);
            $table->string('full_name', 150);
            $table->string('phone', 25)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('category', 14)->default('staf_kantor');
            $table->string('level', 50)->nullable();
            $table->date('start_date');                       // tanggal bergabung
            $table->date('position_start_date')->nullable();  // tanggal menjabat
            $table->date('contract_start_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->date('end_date')->nullable();             // tanggal berhenti, diisi sistem saat dinonaktifkan
            $table->string('status', 12)->default('aktif');
            $table->string('birth_place', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 12)->nullable();
            $table->string('religion', 10)->nullable();
            $table->string('blood_type', 2)->nullable();
            $table->text('family_card_number')->nullable();   // terenkripsi
            $table->text('national_id_number')->nullable();   // terenkripsi
            $table->text('address')->nullable();
            $table->string('domicile_city', 100)->nullable();
            $table->string('id_card_city', 100)->nullable();
            $table->string('marital_status', 14)->nullable();
            $table->string('last_education', 3)->nullable();
            $table->string('school_name', 150)->nullable();
            $table->string('major', 100)->nullable();
            $table->decimal('gpa', 5, 2)->nullable();
            $table->smallInteger('entry_year')->nullable();
            $table->smallInteger('graduation_year')->nullable();
            $table->text('tax_number')->nullable();           // terenkripsi
            $table->string('bank_name', 100)->nullable();
            $table->text('bank_account_number')->nullable(); // terenkripsi
            $table->string('bank_account_holder', 150)->nullable();
            $table->smallInteger('annual_leave_days')->nullable(); // kosong = mengikuti bawaan perusahaan
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['company_id', 'employee_code']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'start_date']);
            $table->index(['company_id', 'contract_end_date']);
            $table->index(['company_id', 'department_id']);
            $table->index(['company_id', 'division_id']);
            $table->index(['company_id', 'position_id']);
            $table->index(['company_id', 'employment_status_id']);
            $table->index(['company_id', 'work_schedule_id']);

            $table->foreign(['company_id', 'department_id'])->references(['company_id', 'id'])->on('departments')->restrictOnDelete();
            $table->foreign(['company_id', 'division_id'])->references(['company_id', 'id'])->on('divisions')->restrictOnDelete();
            $table->foreign(['company_id', 'position_id'])->references(['company_id', 'id'])->on('positions')->restrictOnDelete();
            $table->foreign(['company_id', 'employment_status_id'])->references(['company_id', 'id'])->on('employment_statuses')->restrictOnDelete();
            $table->foreign(['company_id', 'work_schedule_id'])->references(['company_id', 'id'])->on('work_schedules')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_category_chk CHECK (category IN ('staf_kantor', 'sales_lapangan'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_status_chk CHECK (status IN ('aktif', 'nonaktif', 'diarsipkan'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_dates_chk CHECK (end_date IS NULL OR end_date >= start_date)");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_contract_dates_chk CHECK (contract_end_date IS NULL OR contract_start_date IS NULL OR contract_end_date >= contract_start_date)");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_gender_chk CHECK (gender IN ('laki_laki', 'perempuan'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_religion_chk CHECK (religion IN ('islam', 'kristen', 'katolik', 'hindu', 'buddha', 'konghucu'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_blood_type_chk CHECK (blood_type IN ('A', 'B', 'AB', 'O'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_marital_chk CHECK (marital_status IN ('belum_menikah', 'menikah', 'janda', 'duda'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_education_chk CHECK (last_education IN ('sd', 'smp', 'sma', 'd1', 'd2', 'd3', 'd4', 's1', 's2', 's3'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_gpa_chk CHECK (gpa BETWEEN 0 AND 100)");
        DB::statement('ALTER TABLE employees ADD CONSTRAINT employees_annual_leave_chk CHECK (annual_leave_days IS NULL OR annual_leave_days BETWEEN 0 AND 365)');
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_years_chk CHECK ((entry_year IS NULL OR entry_year BETWEEN 1950 AND 2100) AND (graduation_year IS NULL OR graduation_year BETWEEN 1950 AND 2100) AND (entry_year IS NULL OR graduation_year IS NULL OR graduation_year >= entry_year))");
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
