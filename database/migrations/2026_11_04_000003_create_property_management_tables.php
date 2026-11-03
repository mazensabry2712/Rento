<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->decimal('monthly_price', 12, 2);
            $table->unsignedSmallInteger('rooms_count');
            $table->unsignedSmallInteger('bathrooms_count');
            $table->string('property_type', 20)->index();
            $table->string('district');
            $table->text('notes')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('housing_type', 20)->nullable();
            $table->boolean('is_approved')->default(false)->index();
            $table->timestamp('submitted_at')->nullable()->index();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('availability_status', 20)->default('available')->index();
            $table->string('slug')->unique();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['property_type', 'monthly_price']);
            $table->index(['is_approved', 'submitted_at']);
        });

        Schema::create('property_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30)->default('other');
            $table->string('disk', 30)->default('public');
            $table->string('storage_path');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_cover')->default(false);
            $table->timestamps();

            $table->index(['property_id', 'category', 'sort_order']);
        });

        Schema::create('amenities', function (Blueprint $table): void {
            $table->id();
            $table->string('name_ar', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('icon', 100)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('amenity_property', function (Blueprint $table): void {
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['property_id', 'amenity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amenity_property');
        Schema::dropIfExists('amenities');
        Schema::dropIfExists('property_photos');
        Schema::dropIfExists('properties');
    }
};
