<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->timestamp('occupancy_released_at')->nullable()->after('status');
            $table->index(['status', 'occupancy_released_at'], 'bookings_capacity_occupancy_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('bookings_capacity_occupancy_idx');
            $table->dropColumn('occupancy_released_at');
        });
    }
};
