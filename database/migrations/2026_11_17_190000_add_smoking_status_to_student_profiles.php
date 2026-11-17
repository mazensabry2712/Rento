<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('student_profiles', 'smoking_status')) {
            Schema::table('student_profiles', function (Blueprint $table): void {
                $table->string('smoking_status', 16)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('student_profiles', 'smoking_status')) {
            Schema::table('student_profiles', function (Blueprint $table): void {
                $table->dropColumn('smoking_status');
            });
        }
    }
};
