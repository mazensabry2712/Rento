<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use Illuminate\\Support\\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->string('code', 32)->nullable()->unique();
        });

        Schema::create('property_code_registry', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')
                ->nullable()
                ->unique()
                ->constrained('properties')
                ->nullOnDelete();
            $table->string('code', 32)->unique();
            $table->timestamps();
        });

        DB::table('properties')
            ->select('id')
            ->orderBy('id')
            ->chunkById(250, function ($properties): void {
                foreach ($properties as $property) {
                    $registryId = DB::table('property_code_registry')->insertGetId([
                        'property_id' => $property->id,
                        'code' => 'TMP-'.Str::random(20),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $code = 'RNT-'.str_pad((string) $registryId, 8, '0', STR_PAD_LEFT);

                    DB::table('property_code_registry')
                        ->where('id', $registryId)
                        ->update(['code' => $code, 'updated_at' => now()]);

                    DB::table('properties')
                        ->where('id', $property->id)
                        ->update(['code' => $code]);
                }
            });

        // Existing listings have been backfilled. The model generates a code
        // before every new Property insert; enforce the same rule in the DB.
        Schema::table('properties', function (Blueprint $table): void {
            $table->string('code', 32)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_code_registry');

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
