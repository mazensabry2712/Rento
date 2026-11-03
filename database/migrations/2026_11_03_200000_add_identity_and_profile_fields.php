<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->renameColumn('name', 'full_name');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('tenant')->index();
            $table->string('gender', 10)->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('national_id')->nullable();
            $table->string('governorate', 100)->nullable();
        });

        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('college');
            $table->string('verification_status', 20)->default('pending')->index();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('user_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('disk', 50)->default('local');
            $table->string('storage_path');
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size_bytes');
            $table->string('review_status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_documents');
        Schema::dropIfExists('student_profiles');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'role',
                'gender',
                'phone',
                'national_id',
                'governorate',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->renameColumn('full_name', 'name');
        });
    }
};
