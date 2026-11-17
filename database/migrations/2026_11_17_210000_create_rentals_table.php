<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rentals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('pending_confirmation');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->json('rent_snapshot');
            $table->json('deposit_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status'], 'rentals_booking_status_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'rentals_tenant_status_created_idx');
            $table->index(['property_id', 'status'], 'rentals_property_status_idx');
            $table->index(['status', 'starts_on'], 'rentals_status_start_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rentals');
    }
};
