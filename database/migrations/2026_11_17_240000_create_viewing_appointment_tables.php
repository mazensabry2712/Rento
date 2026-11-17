<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('viewing_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 16)->default('open');
            $table->timestamps();

            $table->index(['property_id', 'status', 'starts_at'], 'viewing_slots_property_status_start_idx');
        });

        Schema::create('viewing_appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('viewing_slot_id')->constrained('viewing_slots')->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['requester_id', 'status', 'created_at'], 'viewing_appointments_requester_status_idx');
            $table->index(['property_id', 'status'], 'viewing_appointments_property_status_idx');
            $table->index(['viewing_slot_id', 'status'], 'viewing_appointments_slot_status_idx');
        });

        Schema::create('viewing_appointment_reschedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('viewing_appointment_id')->constrained('viewing_appointments')->cascadeOnDelete();
            $table->foreignId('requested_slot_id')->constrained('viewing_slots')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['requested_slot_id', 'status'], 'viewing_reschedules_slot_status_idx');
            $table->index(['viewing_appointment_id', 'status'], 'viewing_reschedules_appointment_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('viewing_appointment_reschedules');
        Schema::dropIfExists('viewing_appointments');
        Schema::dropIfExists('viewing_slots');
    }
};
