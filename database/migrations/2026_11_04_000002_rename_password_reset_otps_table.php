<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('password_reset_otps') && ! Schema::hasTable('password_resets')) {
            Schema::rename('password_reset_otps', 'password_resets');
        }

        if (Schema::hasTable('password_resets') && ! Schema::hasColumn('password_resets', 'purpose')) {
            Schema::table('password_resets', function (Blueprint $table): void {
                $table->string('purpose', 32)->default('password_reset')->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('password_resets') && Schema::hasColumn('password_resets', 'purpose')) {
            Schema::table('password_resets', function (Blueprint $table): void {
                $table->dropColumn('purpose');
            });
        }

        if (Schema::hasTable('password_resets') && ! Schema::hasTable('password_reset_otps')) {
            Schema::rename('password_resets', 'password_reset_otps');
        }
    }
};
