<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectPropertyRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Property;
use App\Services\NotificationDispatcher;
use App\Support\LookupCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminPropertyModerationController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->listing(Property::query()
            ->where('status', 'pending')
            ->whereNotNull('submitted_at')
            ->whereNull('reviewed_at'));
    }

    public function all(Request $request): JsonResponse
    {
        $governorates = app(LookupCatalog::class)->governorateValues();
        $cities = array_column(
            config('egypt_cities.'.$request->input('governorate'), []),
            'value',
        );

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['draft', 'pending', 'approved', 'cancelled', 'all'])],
            'search' => ['sometimes', 'string', 'max:255'],
            'property_type' => ['sometimes', Rule::in(['student', 'tenant'])],
            'housing_type' => ['sometimes', Rule::in(['boys', 'girls'])],
            'availability_status' => ['sometimes', Rule::in(['available', 'rented'])],
            'governorate' => ['sometimes', 'string', Rule::in($governorates)],
            'city' => ['sometimes', 'string', Rule::in($cities)],
            'min_price' => ['sometimes', 'numeric', 'min:0'],
            'max_price' => [
                'sometimes',
                'numeric',
                'min:0',
                Rule::when($request->filled('min_price'), ['gte:min_price']),
            ],
            'from' => ['sometimes', 'date'],
            'to' => [
                'sometimes',
                'date',
                Rule::when($request->filled('from'), ['after_or_equal:from']),
            ],
        ]);

        $status = $validated['status'] ?? 'all';
        $searchTerm = trim((string) ($validated['search'] ?? ''));

        $query = Property::query()
            ->when($status !== 'all', function (Builder $builder) use ($status): void {
                if ($status === 'draft') {
                    $builder->where('status', 'pending')
                        ->whereNull('submitted_at');

                    return;
                }

                if ($status === 'pending') {
                    $builder->where('status', 'pending')
                        ->whereNotNull('submitted_at')
                        ->whereNull('reviewed_at');

                    return;
                }

                $builder->where('status', $status);
            })
            ->when(isset($validated['property_type']), fn (Builder $builder) => $builder->where('property_type', $validated['property_type']))
            ->when(isset($validated['housing_type']), fn (Builder $builder) => $builder->where('housing_type', $validated['housing_type']))
            ->when(isset($validated['availability_status']), fn (Builder $builder) => $builder->where('availability_status', $validated['availability_status']))
            ->when(isset($validated['governorate']), fn (Builder $builder) => $builder->where('governorate', $validated['governorate']))
            ->when(isset($validated['city']), fn (Builder $builder) => $builder->where('city', $validated['city']))
            ->when(isset($validated['min_price']), fn (Builder $builder) => $builder->where('monthly_price', '>=', $validated['min_price']))
            ->when(isset($validated['max_price']), fn (Builder $builder) => $builder->where('monthly_price', '<=', $validated['max_price']))
            ->when(isset($validated['from']), fn (Builder $builder) => $builder->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $builder) => $builder->whereDate('created_at', '<=', $validated['to']))
            ->when($searchTerm !== '', function (Builder $builder) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';

                $builder->where(function (Builder $search) use ($term, $searchTerm): void {
                    $search->where('title', 'like', $term)
                        ->orWhere('district', 'like', $term)
                        ->orWhere('code', $searchTerm)
                        ->when(
                            ctype_digit($searchTerm),
                            fn (Builder $query) => $query->orWhere('properties.id', (int) $searchTerm),
                        )
                        ->orWhereHas('owner', fn (Builder $owner) => $owner
                            ->where('full_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('email', 'like', $term));
                });
            });

        $summaryRecord = Property::query()->selectRaw(<<<'SQL'
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' AND submitted_at IS NULL THEN 1 ELSE 0 END) AS drafts,
            SUM(CASE WHEN status = 'pending' AND submitted_at IS NOT NULL AND reviewed_at IS NULL THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
            SUM(CASE WHEN status = 'approved' AND availability_status = 'available' THEN 1 ELSE 0 END) AS available,
            SUM(CASE WHEN status = 'approved' AND availability_status = 'rented' THEN 1 ELSE 0 END) AS rented
            SQL)->first();

        $summary = collect(['total', 'drafts', 'pending', 'approved', 'cancelled', 'available', 'rented'])
            ->mapWithKeys(fn (string $key): array => [$key => (int) ($summaryRecord?->{$key} ?? 0)])
            ->all();

        return $this->listing($query, $summary);
    }

    /**
     * @param  Builder<Property>  $query
     * @param  array<string, int>  $summary
     */
    private function listing(Builder $query, array $summary = []): JsonResponse
    {
        $properties = $query
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return PropertyResource::collection($properties)
            ->additional(['success' => true, 'summary' => $summary])
            ->response();
    }

    public function show(int $property): JsonResponse
    {
        $property = Property::query()
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->findOrFail($property);

        return response()->json([
            'success' => true,
            'data' => ['property' => new PropertyResource($property)],
        ]);
    }

    public function approve(Request $request, int $property): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $property): Property {
            $record = Property::query()->lockForUpdate()->findOrFail($property);

            if ($record->status !== 'pending' || $record->submitted_at === null) {
                throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException(
                    'Only pending properties can be approved.',
                );
            }

            $hasRoomInventory = $record->rooms()->exists();

            if ($hasRoomInventory) {
                $activeRoomIds = DB::table('property_rooms')
                    ->where('property_id', $record->id)
                    ->where('is_active', true)
                    ->select('id');
                $capacity = (int) DB::table('property_rooms')
                    ->where('property_id', $record->id)
                    ->where('is_active', true)
                    ->sum('beds_count');
                $occupiedBeds = (int) $record->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->whereIn('room_id', $activeRoomIds)
                    ->sum('beds_count');
                $availability = $capacity > $occupiedBeds ? 'available' : 'rented';
            } else {
                $capacity = $record->capacity ?? ($record->property_type === 'tenant' ? 1 : null);
                $occupiedBeds = (int) $record->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->whereNull('room_id')
                    ->sum('beds_count');
                $availability = $capacity === null || $occupiedBeds < $capacity
                    ? 'available'
                    : 'rented';
            }

            $record->forceFill([
                'status' => 'approved',
                'is_approved' => true,
                'cancellation_reason' => null,
                'cancelled_at' => null,
                'cancelled_by_user_id' => null,
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'availability_status' => $availability,
            ])->save();

            return $record;
        });

        $record->loadMissing('owner');

        if ($record->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $record->owner,
                'property_approved',
                'تمت الموافقة على عقارك',
                'تمت الموافقة على عقارك «'.$record->title.'» وأصبح متاحًا للمستخدمين.',
                ['property_id' => (string) $record->id],
            );
        }

        $record->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos']);
        $record->loadCount([
            'bookings as approved_bookings_count' => fn ($bookings) => $bookings
                ->where('status', 'approved'),
        ]);
        $record->loadSum([
            'bookings as approved_booked_beds_count' => fn ($bookings) => $bookings
                ->where('status', 'approved')
                ->whereNull('occupancy_released_at'),
        ], 'beds_count');

        return response()->json([
            'success' => true,
            'message' => 'Property approved successfully.',
            'data' => ['property' => new PropertyResource($record)],
        ]);
    }

    public function cancel(RejectPropertyRequest $request, int $property): JsonResponse
    {
        $property = Property::query()->findOrFail($property);

        if ($property->status !== 'pending' || $property->submitted_at === null) {
            return response()->json(['success' => false, 'message' => 'Only pending properties can be cancelled.'], Response::HTTP_CONFLICT);
        }

        $property->forceFill([
            'status' => 'cancelled',
            'is_approved' => false,
            'cancellation_reason' => $request->validated('reason'),
            'cancelled_at' => now(),
            'cancelled_by_user_id' => $request->user()->id,
            'reviewed_by_admin_id' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        $property->loadMissing('owner');

        if ($property->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $property->owner,
                'property_rejected',
                'تحديث بخصوص مراجعة عقارك',
                'لم تتم الموافقة على عقارك «'.$property->title.'». السبب: '.$property->cancellation_reason,
                ['property_id' => (string) $property->id],
            );
        }

        $property->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->loadCount([
                'bookings as approved_bookings_count' => fn ($bookings) => $bookings
                    ->where('status', 'approved'),
            ])
            ->loadSum([
                'bookings as approved_booked_beds_count' => fn ($bookings) => $bookings
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at'),
            ], 'beds_count');

        return response()->json([
            'success' => true,
            'message' => 'Property cancelled successfully.',
            'data' => ['property' => new PropertyResource($property)],
        ]);
    }

    public function updateAvailability(Request $request, int $property): JsonResponse
    {
        $validated = $request->validate([
            'availability_status' => ['required', Rule::in(['available', 'rented'])],
        ]);

        $record = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $property, $validated): Property {
            $record = Property::query()->lockForUpdate()->findOrFail($property);

            if ($record->status !== 'approved' || ! $record->is_approved) {
                throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException(
                    'لا يمكن تغيير توافر عقار غير معتمد.',
                );
            }

            if ($validated['availability_status'] === 'available') {
                $hasRoomInventory = $record->rooms()->exists();

                if ($hasRoomInventory) {
                    $activeRooms = $record->rooms()->where('is_active', true);
                    $capacity = (int) (clone $activeRooms)->sum('beds_count');
                    $occupied = (int) $record->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->whereIn('room_id', (clone $activeRooms)->select('id'))
                        ->sum('beds_count');
                } else {
                    $capacity = $record->capacity
                        ?? ($record->property_type === 'tenant' ? 1 : null);
                    $occupied = (int) $record->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->sum('beds_count');
                }

                if ($capacity !== null && $occupied >= (int) $capacity) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'availability_status' => ['No available places remain in this property.'],
                    ]);
                }
            }

            $record->update(['availability_status' => $validated['availability_status']]);

            return $record;
        });

        $record->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->loadCount([
                'bookings as approved_bookings_count' => fn ($bookings) => $bookings
                    ->where('status', 'approved'),
            ])
            ->loadSum([
                'bookings as approved_booked_beds_count' => fn ($bookings) => $bookings
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at'),
            ], 'beds_count');

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة توافر العقار.',
            'data' => ['property' => new PropertyResource($record)],
        ]);
    }
}
