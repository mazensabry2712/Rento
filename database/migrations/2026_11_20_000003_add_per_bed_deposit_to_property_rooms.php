<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_rooms', function (Blueprint $table): void {
            $table->decimal('deposit_per_bed_amount', 12, 2)
                ->nullable()
                ->after('whole_room_discount_percent');
            $table->text('deposit_per_bed_terms')
                ->nullable()
                ->after('deposit_per_bed_amount');
        });
    }

    public function down(): void
    {
        Schema::table('property_rooms', function (Blueprint $table): void {
            $table->dropColumn([
                'deposit_per_bed_amount',
                'deposit_per_bed_terms',
            ]);
        });
    }
};
