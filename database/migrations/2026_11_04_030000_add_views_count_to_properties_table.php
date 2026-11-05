<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('properties', 'views_count')) {
            return;
        }

        Schema::table('properties', function (Blueprint $table): void {
            $table->unsignedBigInteger('views_count')->default(0)->after('availability_status');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn('views_count');
        });
    }
};
