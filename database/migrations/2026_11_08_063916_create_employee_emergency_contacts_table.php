<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('relationship', 10);
            $table->string('phone', 25);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['employee_id', 'relationship']);
            $table->index('company_id');
        });

        DB::statement("ALTER TABLE employee_emergency_contacts ADD CONSTRAINT employee_emergency_contacts_rel_chk CHECK (relationship IN ('ayah', 'ibu', 'saudara_1', 'saudara_2', 'teman'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_emergency_contacts');
    }
};
