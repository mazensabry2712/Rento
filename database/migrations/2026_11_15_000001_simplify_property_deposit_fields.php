<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->decimal('deposit_amount', 12, 2)->nullable()->after('monthly_price');
        });

        // Safely convert legacy property-level deposits to a fixed EGP amount.
        // Per-person legacy deposits are left untouched because their total cannot
        // be inferred without inventing an occupancy rule.
        DB::table('properties')
            ->where('deposit_enabled', true)
            ->where('deposit_basis', 'property')
            ->whereIn('deposit_calculation_type', ['fixed', 'percentage'])
            ->whereNotNull('deposit_value')
            ->whereNull('deposit_amount')
            ->update([
                'deposit_amount' => DB::raw(
                    "CASE
                        WHEN deposit_calculation_type = 'percentage'
                            THEN ROUND((monthly_price * deposit_value) / 100, 2)
                        ELSE deposit_value
                    END"
                ),
            ]);
    }

    public function down(): void
    {
        // Restore the simple amount into the old fixed/property representation
        // before dropping the new column, so rolling back does not discard values.
        DB::table('properties')
            ->whereNotNull('deposit_amount')
            ->update([
                'deposit_enabled' => true,
                'deposit_calculation_type' => 'fixed',
                'deposit_value' => DB::raw('deposit_amount'),
                'deposit_basis' => 'property',
            ]);

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn('deposit_amount');
        });
    }
};
