<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_memberships', function (Blueprint $table): void {
            $table->unsignedInteger('access_version')->default(1)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('platform_memberships', function (Blueprint $table): void {
            $table->dropColumn('access_version');
        });
    }
};
