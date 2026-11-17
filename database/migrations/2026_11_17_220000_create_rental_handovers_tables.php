<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rentals', function (Blueprint $table): void {
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
        });

        Schema::create('rental_handovers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->string('status', 24)->default('pending_confirmation');
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->json('checklist');
            $table->text('notes')->nullable();
            $table->text('confirmation_notes')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->timestamps();

            $table->unique(['rental_id', 'type'], 'rental_handovers_rental_type_unique');
            $table->index(['status', 'recorded_at'], 'rental_handovers_status_recorded_idx');
        });

        Schema::create('rental_handover_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rental_handover_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('storage_path', 512);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->timestamps();

            $table->index(['rental_handover_id', 'created_at'], 'rental_handover_files_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_handover_attachments');
        Schema::dropIfExists('rental_handovers');

        Schema::table('rentals', function (Blueprint $table): void {
            $table->dropColumn(['checked_in_at', 'checked_out_at']);
        });
    }
};
