<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreFavoriteRequest;
use App\Http\Resources\Api\V1\FavoritePropertyResource;
use App\Models\Favorite;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    /**
     * List the current user's favorites, newest first.
     *
     * Properties that were archived, cancelled or sent back to review are hidden
     * from the list but keep their favorite row, so they reappear if re-approved.
     */
    public function index(Request $request): JsonResponse
    {
        $properties = $request->user()
            ->favoriteProperties()
            ->visibleTo($request->user())
            ->activeCompany()
            ->when($request->user()->role?->value === 'student', function ($query) use ($request): void {
                $housingType = match ($request->user()->gender) {
                    'male' => 'boys',
                    'female' => 'girls',
                    default => null,
                };

                $query->where(fn ($audience) => $audience
                    ->where('properties.property_type', '!=', 'student')
                    ->orWhere('properties.housing_type', $housingType));
            })
            ->where('properties.is_approved', true)
            ->where('properties.status', 'approved')
            ->where('properties.is_hidden', false)
            ->withExists([
                'bookings as viewer_has_approved_booking' => fn ($bookings) => $bookings
                    ->where('tenant_id', $request->user()->id)
                    ->where('status', 'approved'),
            ])
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('id', 'desc')
            ->paginate(20);

        return FavoritePropertyResource::collection($properties)
            ->additional(['success' => true])
            ->response();
    }

    /**
     * Add a property to favorites. Repeating the call is safe (idempotent).
     */
    public function store(StoreFavoriteRequest $request): JsonResponse
    {
        $attributes = [
            'user_id' => $request->user()->id,
            'property_id' => $request->integer('property_id'),
        ];

        try {
            $favorite = Favorite::query()->firstOrCreate($attributes);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created the same row first.
            $favorite = Favorite::query()->where($attributes)->firstOrFail();
        }

        return response()->json([
            'success' => true,
            'message' => $favorite->wasRecentlyCreated
                ? 'Property added to favorites.'
                : 'Property is already in favorites.',
            'data' => [
                'property_id' => $attributes['property_id'],
                'is_favorited' => true,
            ],
        ], $favorite->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Remove a property from favorites. Works for hidden properties too and is idempotent.
     */
    public function destroy(Request $request, int $property): JsonResponse
    {
        Favorite::query()
            ->where('user_id', $request->user()->id)
            ->where('property_id', $property)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Property removed from favorites.',
            'data' => [
                'property_id' => $property,
                'is_favorited' => false,
            ],
        ]);
    }
}
