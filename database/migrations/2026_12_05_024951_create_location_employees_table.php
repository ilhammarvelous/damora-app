<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_employees', function (Blueprint $table) {
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->primary(['location_id', 'employee_id']);
            $table->index('employee_id');
            $table->index('company_id');
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_employees');
    }
};
