<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('property_rooms')) {
            return;
        }

        if (! Schema::hasColumn('property_rooms', 'room_number')) {
            Schema::table('property_rooms', function (Blueprint $table): void {
                $table->unsignedSmallInteger('room_number')->nullable()->after('property_id');
            });
        }

        $propertyIds = DB::table('property_rooms')
            ->select('property_id')
            ->distinct()
            ->orderBy('property_id')
            ->pluck('property_id');

        foreach ($propertyIds as $propertyId) {
            $nextNumber = (int) DB::table('property_rooms')
                ->where('property_id', $propertyId)
                ->max('room_number');

            $missingRoomIds = DB::table('property_rooms')
                ->where('property_id', $propertyId)
                ->whereNull('room_number')
                ->orderBy('id')
                ->pluck('id');

            foreach ($missingRoomIds as $roomId) {
                $nextNumber++;

                DB::table('property_rooms')
                    ->where('id', $roomId)
                    ->update(['room_number' => $nextNumber]);
            }
        }

        if (! Schema::hasIndex('property_rooms', 'property_rooms_property_room_number_unique')) {
            Schema::table('property_rooms', function (Blueprint $table): void {
                $table->unique(
                    ['property_id', 'room_number'],
                    'property_rooms_property_room_number_unique',
                );
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('property_rooms') || ! Schema::hasColumn('property_rooms', 'room_number')) {
            return;
        }

        if (Schema::hasIndex('property_rooms', 'property_rooms_property_room_number_unique')) {
            Schema::table('property_rooms', function (Blueprint $table): void {
                $table->dropUnique('property_rooms_property_room_number_unique');
            });
        }

        Schema::table('property_rooms', function (Blueprint $table): void {
            $table->dropColumn('room_number');
        });
    }
};
