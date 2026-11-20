<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('property_rooms') || ! Schema::hasTable('bookings')) {
            return;
        }

        if (! Schema::hasColumn('property_rooms', 'whole_room_discount_percent')) {
            Schema::table('property_rooms', function (Blueprint $table): void {
                $table->decimal('whole_room_discount_percent', 5, 2)->default(0)->after('beds_count');
            });
        }

        if (! Schema::hasTable('property_room_beds')) {
            Schema::create('property_room_beds', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('property_room_id')->constrained('property_rooms')->cascadeOnDelete();
                $table->unsignedSmallInteger('bed_number');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['property_room_id', 'bed_number'], 'property_room_beds_room_number_unique');
                $table->index(['property_room_id', 'is_active'], 'property_room_beds_room_active_index');
            });
        }

        if (! Schema::hasTable('booking_room_beds')) {
            Schema::create('booking_room_beds', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
                $table->foreignId('property_room_bed_id')->constrained('property_room_beds')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(
                    ['booking_id', 'property_room_bed_id'],
                    'booking_room_beds_booking_bed_unique',
                );
                $table->index('property_room_bed_id', 'booking_room_beds_bed_index');
            });
        }

        if (! Schema::hasColumn('bookings', 'booking_mode')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->string('booking_mode', 24)->nullable()->after('beds_count');
            });
        }

        // Create one physical seat record for each configured bed. Existing bed numbers
        // are preserved, and missing seats are appended without changing existing bookings.
        DB::table('property_rooms')
            ->select(['id', 'beds_count'])
            ->orderBy('id')
            ->chunkById(100, function ($rooms): void {
                foreach ($rooms as $room) {
                    $existingMaximum = (int) DB::table('property_room_beds')
                        ->where('property_room_id', $room->id)
                        ->max('bed_number');

                    $activeCount = (int) DB::table('property_room_beds')
                        ->where('property_room_id', $room->id)
                        ->where('is_active', true)
                        ->count();

                    $nextNumber = $existingMaximum;

                    while ($activeCount < (int) $room->beds_count) {
                        $nextNumber++;
                        DB::table('property_room_beds')->insert([
                            'property_room_id' => $room->id,
                            'bed_number' => $nextNumber,
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $activeCount++;
                    }
                }
            });

        // Backfill active legacy room bookings onto concrete seats where possible.
        // This prevents a pending/approved old request from being offered again.
        DB::table('bookings')
            ->join('property_rooms', 'property_rooms.id', '=', 'bookings.room_id')
            ->whereIn('bookings.status', ['pending', 'approved'])
            ->whereNull('bookings.occupancy_released_at')
            ->whereNull('bookings.booking_mode')
            ->select([
                'bookings.id',
                'bookings.room_id',
                'bookings.beds_count',
                'property_rooms.pricing_unit',
            ])
            ->orderBy('bookings.id')
            ->chunkById(100, function ($bookings): void {
                foreach ($bookings as $booking) {
                    $seats = DB::table('property_room_beds')
                        ->where('property_room_id', $booking->room_id)
                        ->where('is_active', true)
                        ->whereNotIn('id', function ($query): void {
                            $query->select('property_room_bed_id')->from('booking_room_beds');
                        })
                        ->orderBy('bed_number');

                    $isWholeRoom = $booking->pricing_unit === 'room';
                    if ($isWholeRoom) {
                        $selected = $seats->get();
                    } else {
                        $selected = $seats->limit(max(1, (int) $booking->beds_count))->get();
                    }

                    $expectedCount = $isWholeRoom
                        ? (int) DB::table('property_room_beds')
                            ->where('property_room_id', $booking->room_id)
                            ->where('is_active', true)
                            ->count()
                        : max(1, (int) $booking->beds_count);

                    if ($selected->count() !== $expectedCount || $expectedCount === 0) {
                        continue;
                    }

                    $now = now();
                    foreach ($selected as $seat) {
                        DB::table('booking_room_beds')->insertOrIgnore([
                            'booking_id' => $booking->id,
                            'property_room_bed_id' => $seat->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    DB::table('bookings')->where('id', $booking->id)->update([
                        'booking_mode' => $isWholeRoom ? 'whole_room' : 'bed',
                    ]);
                }
            }, 'bookings.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_room_beds');
        Schema::dropIfExists('property_room_beds');

        if (Schema::hasColumn('bookings', 'booking_mode')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->dropColumn('booking_mode');
            });
        }

        if (Schema::hasColumn('property_rooms', 'whole_room_discount_percent')) {
            Schema::table('property_rooms', function (Blueprint $table): void {
                $table->dropColumn('whole_room_discount_percent');
            });
        }
    }
};
