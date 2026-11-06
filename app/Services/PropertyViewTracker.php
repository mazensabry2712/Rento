<?php

namespace App\Services;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PropertyViewTracker
{
    /**
     * Record a view only when the user is outside the configured deduplication window.
     *
     * The unique property/user pair and conditional update keep concurrent requests
     * from incrementing the aggregate counter more than once in the same window.
     */
    public function record(Property $property, User $viewer): bool
    {
        $now = now();
        $dedupMinutes = max(1, (int) config('sms_ark.views.dedup_minutes', 1440));
        $cutoff = $now->copy()->subMinutes($dedupMinutes);

        $inserted = DB::table('property_views')->insertOrIgnore([
            'property_id' => $property->getKey(),
            'user_id' => $viewer->getKey(),
            'last_viewed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inserted === 1) {
            $property->increment('views_count');

            return true;
        }

        $updated = DB::table('property_views')
            ->where('property_id', $property->getKey())
            ->where('user_id', $viewer->getKey())
            ->where('last_viewed_at', '<=', $cutoff)
            ->update([
                'last_viewed_at' => $now,
                'updated_at' => $now,
            ]);

        if ($updated === 1) {
            $property->increment('views_count');

            return true;
        }

        return false;
    }
}
