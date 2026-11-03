<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('last_login_at')->nullable();
            $table->foreignId('status_changed_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->text('blocked_reason')->nullable();
        });

        // Existing accounts are grandfathered as approved; new registrations remain pending.
        DB::table('users')->update(['status' => 'approved']);

        Schema::table('properties', function (Blueprint $table): void {
            $table->string('status', 20)->default('pending')->index();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('properties')
            ->whereNotNull('rejection_reason')
            ->update(['cancellation_reason' => DB::raw('rejection_reason')]);

        DB::table('properties')
            ->where('is_approved', true)
            ->update(['status' => 'approved']);

        DB::table('properties')
            ->where('is_approved', false)
            ->whereNotNull('submitted_at')
            ->whereNotNull('reviewed_at')
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => DB::raw('reviewed_at'),
                'cancelled_by_user_id' => DB::raw('reviewed_by_admin_id'),
            ]);
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropForeign(['cancelled_by_user_id']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status',
                'cancellation_reason',
                'cancelled_at',
                'cancelled_by_user_id',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['status_changed_by_admin_id']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status',
                'last_login_at',
                'status_changed_by_admin_id',
                'status_changed_at',
                'blocked_reason',
            ]);
        });
    }
};
