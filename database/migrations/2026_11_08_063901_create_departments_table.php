<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            // dipakai kunci tamu komposit dari employees
            $table->unique(['company_id', 'id']);
        });

        // nama unik per perusahaan tanpa memandang huruf besar kecil
        DB::statement('CREATE UNIQUE INDEX departments_company_name_unique ON departments (company_id, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
