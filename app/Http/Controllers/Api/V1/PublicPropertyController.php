<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SearchPropertiesRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Property;
use App\Models\User;
use App\Services\PropertyViewTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicPropertyController extends Controller
{
    public function search(SearchPropertiesRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $viewer = $request->user('sanctum');

        $properties = Property::query()
            ->visibleTo($viewer instanceof User ? $viewer : null)
            ->when($viewer instanceof User && $viewer->role === UserRole::Student, function ($query) use ($viewer): void {
                $housingType = $viewer->gender === 'male' ? 'boys' : ($viewer->gender === 'female' ? 'girls' : null);
                $query->where(fn ($audience) => $audience
                    ->where('properties.property_type', '!=', 'student')
                    ->orWhere('properties.housing_type', $housingType));
            })
            ->activeCompany()
            ->where('properties.is_hidden', false)
            ->approved()
            ->withApprovedBookingsCount()
            ->when(! $request->boolean('include_rented'), fn ($query) => $query
                ->available()
                ->hasAvailableSpots())
            ->when($viewer instanceof User, fn ($query) => $query->withExists([
                'bookings as viewer_has_approved_booking' => fn ($bookings) => $bookings
                    ->where('tenant_id', $viewer->id)
                    ->where('status', 'approved'),
            ]))
            ->applySearchFilters($filters)
            ->when($request->filled('max_capacity'), fn ($query) => $query->whereRaw(
                Property::REMAINING_SPOTS_SQL.' <= ?',
                [$request->integer('max_capacity')],
            ))
            ->applySearchSort($filters['sort'] ?? null)
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedReviewSummary()
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return PropertyResource::collection($properties)
            ->additional(['success' => true])
            ->response();
    }

    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user('sanctum');

        $query = Property::query()
            ->visibleTo($viewer instanceof User ? $viewer : null)
            ->when($viewer instanceof User && $viewer->role === UserRole::Student, function ($query) use ($viewer): void {
                $housingType = $viewer->gender === 'male' ? 'boys' : ($viewer->gender === 'female' ? 'girls' : null);
                $query->where(fn ($audience) => $audience
                    ->where('properties.property_type', '!=', 'student')
                    ->orWhere('properties.housing_type', $housingType));
            })
            ->activeCompany()
            ->where('properties.is_hidden', false)
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedReviewSummary()
            ->withApprovedBookingsCount()
            ->when(! $request->boolean('include_rented'), fn ($query) => $query
                ->available()
                ->hasAvailableSpots())
            ->where('is_approved', true)
            ->where('status', 'approved');

        if ($request->filled('housing_type')) {
            $query->where('housing_type', $request->string('housing_type'));
        }

        if ($request->filled('min_price')) {
            $query->where('monthly_price', '>=', $request->integer('min_price'));
        }

        if ($request->filled('max_price')) {
            $query->where('monthly_price', '<=', $request->integer('max_price'));
        }

        $minimumAvailableSpots = max(
            $request->integer('capacity', 0),
            $request->integer('min_capacity', 0),
        );
        $remainingSpotsSql = '(properties.capacity - '.Property::APPROVED_BOOKINGS_COUNT_SQL.')';

        if ($minimumAvailableSpots > 0) {
            $query->whereRaw($remainingSpotsSql.' >= ?', [$minimumAvailableSpots]);
        }

        if ($request->filled('max_capacity')) {
            $query->whereRaw($remainingSpotsSql.' <= ?', [$request->integer('max_capacity')]);
        }

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('district', 'like', $term)
                    ->orWhere('notes', 'like', $term);
            });
        }

        match ($request->get('sort', 'newest')) {
            'price_asc' => $query->orderBy('monthly_price'),
            'price_desc' => $query->orderByDesc('monthly_price'),
            'views' => $query->orderByDesc('views_count'),
            default => $query->latest(),
        };

        $properties = $query->paginate(20);

        return PropertyResource::collection($properties)
            ->additional(['success' => true])
            ->response();
    }

    public function show(Request $request, int $id, PropertyViewTracker $viewTracker): JsonResponse
    {
        $viewer = $request->user('sanctum') ?? $request->user();
        $property = Property::query()
            ->visibleTo($viewer instanceof User ? $viewer : null)
            ->when($viewer instanceof User && $viewer->role === UserRole::Student, function ($query) use ($viewer): void {
                $housingType = $viewer->gender === 'male' ? 'boys' : ($viewer->gender === 'female' ? 'girls' : null);
                $query->where(fn ($audience) => $audience
                    ->where('properties.property_type', '!=', 'student')
                    ->orWhere('properties.housing_type', $housingType));
            })
            ->activeCompany()
            ->where('properties.is_hidden', false)
            ->when($viewer instanceof User, fn ($query) => $query->withExists([
                'bookings as viewer_has_approved_booking' => fn ($bookings) => $bookings
                    ->where('tenant_id', $viewer->id)
                    ->where('status', 'approved'),
            ]))
            ->withApprovedBookingsCount()
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedReviewSummary()
            ->where('is_approved', true)
            ->where('status', 'approved')
            ->findOrFail($id);

        if ($viewer instanceof User) {
            $viewTracker->record($property, $viewer);
        }

        return response()->json([
            'success' => true,
            'data' => new PropertyResource($property),
        ]);
    }
}
