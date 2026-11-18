<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_cancellation_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('responded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->text('reason');
            $table->text('response_notes')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['rental_id', 'status'], 'rental_cancel_requests_status_idx');
            $table->index(['requested_by_user_id', 'created_at'], 'rental_cancel_requests_user_idx');
        });

        Schema::create('rental_renewal_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('responded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->date('previous_ends_on');
            $table->date('proposed_ends_on');
            $table->text('notes')->nullable();
            $table->text('response_notes')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['rental_id', 'status'], 'rental_renewal_requests_status_idx');
            $table->index(['requested_by_user_id', 'created_at'], 'rental_renewal_requests_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_renewal_requests');
        Schema::dropIfExists('rental_cancellation_requests');
    }
};
