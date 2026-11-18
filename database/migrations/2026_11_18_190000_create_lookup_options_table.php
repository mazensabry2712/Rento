<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lookup_options', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 24);
            $table->string('value', 191);
            $table->string('label', 191);
            $table->string('parent_value', 191)->default('');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['type', 'value', 'parent_value'], 'lookup_options_type_value_parent_unique');
            $table->index(['type', 'is_active', 'sort_order'], 'lookup_options_active_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lookup_options');
    }
};
