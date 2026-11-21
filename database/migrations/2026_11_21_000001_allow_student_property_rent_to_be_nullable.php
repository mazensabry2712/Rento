<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->decimal('monthly_price', 12, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('properties')->whereNull('monthly_price')->exists()) {
            throw new RuntimeException(
                'Cannot make properties.monthly_price non-nullable while student listings without a rent amount exist.',
            );
        }

        Schema::table('properties', function (Blueprint $table): void {
            $table->decimal('monthly_price', 12, 2)->nullable(false)->change();
        });
    }
};
