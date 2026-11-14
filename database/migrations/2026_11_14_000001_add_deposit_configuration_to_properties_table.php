<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->boolean('deposit_enabled')->default(false)->after('monthly_price');
            $table->string('deposit_calculation_type', 20)->nullable()->after('deposit_enabled');
            $table->decimal('deposit_value', 12, 2)->nullable()->after('deposit_calculation_type');
            $table->string('deposit_basis', 20)->nullable()->after('deposit_value');
            $table->json('deposit_installments')->nullable()->after('deposit_basis');
            $table->boolean('deposit_refundable')->default(true)->after('deposit_installments');
            $table->text('deposit_terms')->nullable()->after('deposit_refundable');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn([
                'deposit_enabled',
                'deposit_calculation_type',
                'deposit_value',
                'deposit_basis',
                'deposit_installments',
                'deposit_refundable',
                'deposit_terms',
            ]);
        });
    }
};
