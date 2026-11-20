<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Support\EgyptLocationLabels;
use App\Support\LookupCatalog;
use App\Support\PropertyDeposit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminBookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $governorates = app(LookupCatalog::class)->governorateValues();
        $cities = array_column(
            config('egypt_cities.'.$request->input('governorate'), []),
            'value',
        );

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'cancelled', 'all'])],
            'role' => ['sometimes', Rule::in(['student', 'tenant', ...UserRole::propertyManagerValues()])],
            'search' => ['sometimes', 'string', 'max:255'],
            'governorate' => ['sometimes', 'string', Rule::in($governorates)],
            'city' => ['sometimes', 'string', Rule::in($cities)],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $status = $validated['status'] ?? 'all';
        $searchTerm = trim((string) ($validated['search'] ?? ''));

        $bookings = Booking::query()
            ->with([
                'tenant:id,full_name,email,phone,role,governorate',
                'property' => function (BelongsTo $property): void {
                    $property->getQuery()
                        ->select([
                            'id',
                            'user_id',
                            'code',
                            'title',
                            'district',
                            'governorate',
                            'city',
                            'monthly_price',
                            'property_type',
                            'housing_type',
                            'capacity',
                            'status',
                            'availability_status',
                            'views_count',
                            'has_elevator',
                            'floor_number',
                        ])
                        ->withApprovedBookingsCount()
                        ->with('owner:id,full_name,phone,email');
                },
            ])
            ->when(
                $status !== 'all',
                fn (Builder $query) => $query->where('status', $status),
            )
            ->when(isset($validated['role']), function (Builder $query) use ($validated): void {
                $roles = $validated['role'] === 'owner'
                    ? UserRole::propertyManagerValues()
                    : [$validated['role']];

                $query->whereHas('tenant', fn (Builder $tenant) => $tenant->whereIn('role', $roles));
            })
            ->when(isset($validated['governorate']), fn (Builder $query) => $query->whereHas(
                'property',
                fn (Builder $property) => $property->where('governorate', $validated['governorate']),
            ))
            ->when(isset($validated['city']), fn (Builder $query) => $query->whereHas(
                'property',
                fn (Builder $property) => $property->where('city', $validated['city']),
            ))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';

                $query->where(function (Builder $search) use ($term, $searchTerm): void {
                    $search
                        ->when(
                            ctype_digit($searchTerm),
                            fn (Builder $match) => $match
                                ->whereKey((int) $searchTerm)
                                ->orWhereHas('tenant', fn (Builder $tenant) => $tenant->whereKey((int) $searchTerm)),
                        )
                        ->orWhereHas('tenant', fn (Builder $tenant) => $tenant
                            ->where('full_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('email', 'like', $term))
                        ->orWhereHas('property', fn (Builder $property) => $property
                            ->where('title', 'like', $term)
                            ->orWhere('district', 'like', $term)
                            ->orWhere('city', 'like', $term)
                            ->orWhere('governorate', 'like', $term)
                            ->orWhere('code', 'like', $term)
                            ->orWhereHas('owner', fn (Builder $owner) => $owner
                                ->where('full_name', 'like', $term)
                                ->orWhere('phone', 'like', $term)
                                ->orWhere('email', 'like', $term)));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Booking $booking): array => $this->payload($booking));

        $summaryRecord = Booking::query()->selectRaw(<<<'SQL'
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
            SQL)->first();

        $summary = collect(['total', 'pending', 'approved', 'rejected', 'cancelled'])
            ->mapWithKeys(fn (string $key): array => [$key => (int) ($summaryRecord?->{$key} ?? 0)])
            ->all();

        return response()->json([
            'success' => true,
            'data' => $bookings->items(),
            'links' => [
                'first' => $bookings->url(1),
                'last' => $bookings->url($bookings->lastPage()),
                'prev' => $bookings->previousPageUrl(),
                'next' => $bookings->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
            ],
            'summary' => $summary,
        ]);
    }

    public function show(int $booking): JsonResponse
    {
        $record = Booking::query()
            ->with([
                'tenant:id,full_name,email,phone,role,governorate',
                'property' => function (BelongsTo $property): void {
                    $property->getQuery()
                        ->select([
                            'id',
                            'user_id',
                            'code',
                            'title',
                            'district',
                            'governorate',
                            'city',
                            'monthly_price',
                            'property_type',
                            'housing_type',
                            'capacity',
                            'status',
                            'availability_status',
                            'views_count',
                            'has_elevator',
                            'floor_number',
                        ])
                        ->withApprovedBookingsCount()
                        ->with('owner:id,full_name,phone,email');
                },
            ])
            ->findOrFail($booking);

        return response()->json([
            'success' => true,
            'data' => ['booking' => $this->payload($record)],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Booking $booking): array
    {
        $tenant = $booking->tenant;
        $property = $booking->property;
        $owner = $property?->owner;
        $capacity = $property?->capacity;
        $approvedBookings = (int) ($property?->approved_bookings_count ?? 0);

        return [
            'id' => $booking->id,
            'status' => $booking->status,
            'notes' => $booking->notes,
            'created_at' => $booking->created_at,
            'updated_at' => $booking->updated_at,
            'requester' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->full_name,
                'email' => $tenant->email,
                'phone' => $tenant->phone,
                'role' => $tenant->role?->value ?? $tenant->role,
                'governorate' => EgyptLocationLabels::governorate($tenant->governorate),
                'governorate_value' => $tenant->governorate,
            ] : null,
            'property' => $property ? [
                'id' => $property->id,
                'code' => $property->code,
                'title' => $property->title,
                'district' => $property->district,
                ...EgyptLocationLabels::fields($property->governorate, $property->city),
                'monthly_price' => (float) $property->monthly_price,
                'has_elevator' => $property->has_elevator,
                'floor_number' => $property->floor_number,
                'deposit' => PropertyDeposit::normalizeSnapshot($booking->deposit_snapshot),
                'property_type' => $property->property_type,
                'housing_type' => $property->housing_type,
                'capacity' => $capacity,
                'approved_bookings_count' => $approvedBookings,
                'available_spots' => $capacity !== null ? max(0, (int) $capacity - $approvedBookings) : null,
                'status' => $property->status,
                'availability_status' => $property->availability_status,
                'views_count' => (int) $property->views_count,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->full_name,
                'email' => $owner->email,
                'phone' => $owner->phone,
            ] : null,
        ];
    }
}
