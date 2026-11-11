<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->string('governorate', 100)->nullable()->after('district');
            $table->string('city', 150)->nullable()->after('governorate');
            $table->text('address_description')->nullable()->after('city');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn([
                'governorate',
                'city',
                'address_description',
            ]);
        });
    }
};
