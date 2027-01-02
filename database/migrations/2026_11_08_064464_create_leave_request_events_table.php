<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('leave_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 10);
            $table->text('note')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['leave_request_id', 'created_at']);
            $table->index('user_id');
        });

        DB::statement("ALTER TABLE leave_request_events ADD CONSTRAINT leave_request_events_action_chk CHECK (action IN ('submit', 'updated', 'approved', 'rejected', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_request_events');
    }
};
