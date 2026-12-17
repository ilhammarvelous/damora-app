<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employment_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->boolean('has_end_date')->default(false);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['company_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX employment_statuses_company_name_unique ON employment_statuses (company_id, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_statuses');
    }
};
