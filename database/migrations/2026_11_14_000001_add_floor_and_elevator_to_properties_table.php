<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            // Nullable keeps existing listings and older Flutter clients compatible; the updated Add Property form should send both values.
            $table->boolean('has_elevator')->nullable()->after('monthly_price');
            $table->smallInteger('floor_number')->nullable()->after('has_elevator');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn(['has_elevator', 'floor_number']);
        });
    }
};
