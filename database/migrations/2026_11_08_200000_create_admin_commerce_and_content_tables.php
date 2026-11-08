<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            $table->string('calculation_type', 20)->default('percentage');
            $table->decimal('rate', 12, 4)->default(0);
            $table->string('basis', 30)->default('first_month_rent');
            $table->string('frequency', 20)->default('one_time');
            $table->string('payer', 20)->default('owner');
            $table->char('currency', 3)->default('EGP');
            $table->timestamps();
        });

        Schema::create('commission_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->decimal('discount_percentage', 5, 2)->default(100);
            $table->string('audience', 20)->default('all');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('commission_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('rent_amount', 12, 2)->default(0);
            $table->decimal('commission_base', 12, 2)->default(0);
            $table->decimal('commission_rate', 12, 4)->default(0);
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('discount_percentage', 5, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->char('currency', 3)->default('EGP');
            $table->json('settings_snapshot')->nullable();
            $table->string('status', 20)->default('estimated');
            $table->timestamp('accrued_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['booking_id', 'status']);
        });

        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('path', 255);
            $table->string('method', 10);
            $table->unsignedSmallInteger('status_code');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['admin_user_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        Schema::create('cms_contents', function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 30);
            $table->string('title', 180);
            $table->longText('body')->nullable();
            $table->string('locale', 8)->default('ar');
            $table->string('image_url', 2048)->nullable();
            $table->string('target_url', 2048)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['content_type', 'is_active', 'sort_order']);
        });

        $now = now();
        DB::table('commission_settings')->insert([
            'id' => 1,
            'is_enabled' => false,
            'calculation_type' => 'percentage',
            'rate' => 0,
            'basis' => 'first_month_rent',
            'frequency' => 'one_time',
            'payer' => 'owner',
            'currency' => 'EGP',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('commission_campaigns')->insert([
            'name' => 'عرض إطلاق رينتو',
            'discount_percentage' => 100,
            'audience' => 'all',
            'is_active' => true,
            'starts_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_contents');
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('commission_entries');
        Schema::dropIfExists('commission_campaigns');
        Schema::dropIfExists('commission_settings');
    }
};
