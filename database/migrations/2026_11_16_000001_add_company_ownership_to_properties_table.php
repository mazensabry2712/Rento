<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->foreignId('primary_owner_user_id')
                ->nullable()
                ->after('id')
                ->constrained('users')
                ->restrictOnDelete();
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->foreignId('company_id')
                ->nullable()
                ->after('user_id')
                ->constrained()
                ->nullOnDelete();
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->after('company_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->index(
                ['company_id', 'status', 'created_at'],
                'properties_company_status_created_index',
            );
        });

        DB::table('companies')
            ->whereNull('primary_owner_user_id')
            ->orderBy('id')
            ->select('id')
            ->chunkById(100, function ($companies): void {
                foreach ($companies as $company) {
                    $managerId = DB::table('company_memberships')
                        ->where('company_id', $company->id)
                        ->orderBy('id')
                        ->value('user_id');

                    if ($managerId !== null) {
                        DB::table('companies')
                            ->where('id', $company->id)
                            ->update(['primary_owner_user_id' => $managerId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropIndex('properties_company_status_created_index');
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('primary_owner_user_id');
        });
    }
};
