<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Property;
use App\Models\PropertyRoom;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\RoomBedInventory;
use App\Support\PropertyDeposit;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompanyPropertyRoomController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function index(Request $request, Company $company, int $property): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.view');

        $record = Property::query()
            ->where('company_id', $company->id)
            ->findOrFail($property);

        $rooms = $this->roomQuery($company, $record->id)
            ->get()
            ->map(fn (PropertyRoom $room): array => $this->payload($company, $record, $room))
            ->values();

        return response()->json([
            'success' => true,
            'data' => ['rooms' => $rooms],
        ]);
    }

    public function store(Request $request, Company $company, int $property): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.update');
        $validated = $this->validatedRoom($request, true);
        PropertyDeposit::assertPerBedAmountWithinRent($validated);

        $room = DB::transaction(function () use ($request, $company, $actor, $property, $validated): PropertyRoom {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.update');

            $lockedProperty = Property::query()
                ->where('company_id', $company->id)
                ->whereKey($property)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedProperty->rooms()->exists() && $lockedProperty->bookings()->exists()) {
                throw new ConflictHttpException(
                    'Room inventory must be configured before booking requests are created for this property.',
                );
            }

            $nextRoomNumber = ((int) PropertyRoom::query()
                ->where('property_id', $lockedProperty->id)
                ->max('room_number')) + 1;
            $room = $lockedProperty->rooms()->create(array_merge($validated, [
                'room_number' => $nextRoomNumber,
            ]));
            app(RoomBedInventory::class)->sync($room, (int) $room->beds_count);
            $this->syncPropertyRoomTotals($lockedProperty);
            $this->returnPropertyToReview($lockedProperty);
            $this->audit($request, $company, $actor, $lockedProperty, 'company.property_room_created', [
                'room_id' => $room->id,
            ]);

            return $room;
        });

        $room = $this->roomQuery($company, $property)->findOrFail($room->id);

        return response()->json([
            'success' => true,
            'message' => 'Room created successfully.',
            'data' => ['room' => $this->payload($company, $room->property, $room)],
        ], Response::HTTP_CREATED);
    }

    public function update(Request $request, Company $company, int $property, int $room): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.update');
        $validated = $this->validatedRoom($request, false);

        DB::transaction(function () use ($request, $company, $actor, $property, $room, $validated): void {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.update');

            $lockedProperty = Property::query()
                ->where('company_id', $company->id)
                ->whereKey($property)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedRoom = PropertyRoom::query()
                ->where('property_id', $lockedProperty->id)
                ->lockForUpdate()
                ->findOrFail($room);

            if (array_intersect([
                'deposit_per_bed_amount',
                'monthly_price',
                'pricing_unit',
                'beds_count',
                'whole_room_discount_percent',
            ], array_keys($validated)) !== []) {
                PropertyDeposit::assertPerBedAmountWithinRent($validated, $lockedRoom);
            }

            if (isset($validated['pricing_unit'])
                && $validated['pricing_unit'] !== $lockedRoom->pricing_unit
                && $lockedRoom->bookings()->exists()) {
                throw new ConflictHttpException('Room pricing unit cannot change after booking history exists.');
            }

            if (array_key_exists('is_active', $validated)
                && ! filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN)
                && $lockedRoom->bookings()->whereIn('status', ['pending', 'approved'])->exists()) {
                throw new ConflictHttpException('A room with pending or approved booking requests cannot be deactivated.');
            }

            if (isset($validated['beds_count'])) {
                $occupiedBeds = (int) $lockedRoom->bookings()
                    ->whereIn('status', ['pending', 'approved'])
                    ->whereNull('occupancy_released_at')
                    ->sum('beds_count');

                if ((int) $validated['beds_count'] < $occupiedBeds) {
                    throw ValidationException::withMessages([
                        'beds_count' => ['The number of beds cannot be lower than the currently occupied beds.'],
                    ]);
                }
            }

            $lockedRoom->fill($validated)->save();
            if (isset($validated['beds_count'])) {
                app(RoomBedInventory::class)->sync($lockedRoom, (int) $validated['beds_count']);
            }
            $this->syncPropertyRoomTotals($lockedProperty);
            $this->returnPropertyToReview($lockedProperty);
            $this->audit($request, $company, $actor, $lockedProperty, 'company.property_room_updated', [
                'room_id' => $lockedRoom->id,
                'changed_fields' => array_keys($validated),
            ]);
        });

        $record = $this->roomQuery($company, $property)->findOrFail($room);

        return response()->json([
            'success' => true,
            'message' => 'Room updated successfully.',
            'data' => ['room' => $this->payload($company, $record->property, $record)],
        ]);
    }

    public function destroy(Request $request, Company $company, int $property, int $room): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.update');

        DB::transaction(function () use ($request, $company, $actor, $property, $room): void {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.update');

            $lockedProperty = Property::query()
                ->where('company_id', $company->id)
                ->whereKey($property)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedRoom = $lockedProperty->rooms()->lockForUpdate()->findOrFail($room);

            if ($lockedRoom->bookings()->exists()) {
                throw new ConflictHttpException('A room with booking history cannot be deleted. Mark it inactive instead.');
            }

            if ($lockedRoom->photos()->exists()) {
                throw new ConflictHttpException('Delete the room photos before deleting this room.');
            }

            if ($lockedProperty->rooms()->count() <= 1) {
                throw new ConflictHttpException(
                    'A room-based property must retain at least one room. Add another room before deleting this one.',
                );
            }

            $roomId = $lockedRoom->id;
            $lockedRoom->delete();
            $this->syncPropertyRoomTotals($lockedProperty);
            $this->returnPropertyToReview($lockedProperty);
            $this->audit($request, $company, $actor, $lockedProperty, 'company.property_room_deleted', [
                'room_id' => $roomId,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Room deleted successfully.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedRoom(Request $request, bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$presence, 'string', 'min:1', 'max:120'],
            'monthly_price' => [$presence, 'numeric', 'gt:0', 'max:99999999'],
            'pricing_unit' => [$presence, 'string', 'in:bed,room'],
            'beds_count' => [$presence, 'integer', 'min:1', 'max:50'],
            'whole_room_discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'deposit_per_bed_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999'],
            'deposit_per_bed_terms' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'has_window' => ['sometimes', 'boolean'],
            'has_balcony' => ['sometimes', 'boolean'],
            'has_ac' => ['sometimes', 'boolean'],
            'has_fan' => ['sometimes', 'boolean'],
            'has_private_bathroom' => ['sometimes', 'boolean'],
            'has_desk' => ['sometimes', 'boolean'],
            'has_wardrobe' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
    }

    private function roomQuery(Company $company, int $property): Builder
    {
        return PropertyRoom::query()
            ->where('property_id', $property)
            ->withSum([
                'bookings as approved_booked_beds_count' => fn (Builder $bookings) => $bookings
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at'),
                'bookings as reserved_booked_beds_count' => fn (Builder $bookings) => $bookings
                    ->whereIn('status', ['pending', 'approved'])
                    ->whereNull('occupancy_released_at'),
            ], 'beds_count')
            ->with(['photos', 'beds', 'property' => fn (BelongsTo $query) => $query->where('company_id', $company->id)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Company $company, Property $property, PropertyRoom $room): array
    {
        $occupiedBeds = (int) ($room->approved_booked_beds_count ?? 0);
        $reservedBeds = (int) ($room->reserved_booked_beds_count ?? 0);

        $bedPrice = $room->pricing_unit === 'bed' ? (float) $room->monthly_price : null;
        $wholeRoomBasePrice = $bedPrice !== null
            ? round($bedPrice * (int) $room->beds_count, 2)
            : (float) $room->monthly_price;
        $wholeRoomDiscountPercent = $bedPrice !== null ? (float) $room->whole_room_discount_percent : 0.0;
        $wholeRoomDiscountAmount = round($wholeRoomBasePrice * $wholeRoomDiscountPercent / 100, 2);

        return [
            'id' => $room->id,
            'room_number' => (int) $room->room_number,
            'name' => $room->name,
            'monthly_price' => (float) $room->monthly_price,
            'pricing_unit' => $room->pricing_unit,
            'bed_price' => $bedPrice,
            'whole_room' => [
                'base_price' => $wholeRoomBasePrice,
                'discount_percent' => $wholeRoomDiscountPercent,
                'discount_amount' => $wholeRoomDiscountAmount,
                'final_price' => round($wholeRoomBasePrice - $wholeRoomDiscountAmount, 2),
            ],
            'deposit' => [
                'per_bed_amount' => $room->deposit_per_bed_amount === null ? null : (float) $room->deposit_per_bed_amount,
                'currency' => 'EGP',
                'terms' => $room->deposit_per_bed_terms,
                'is_configured' => $room->deposit_per_bed_amount !== null || filled($room->deposit_per_bed_terms),
            ],
            'beds_count' => (int) $room->beds_count,
            'occupied_beds' => $occupiedBeds,
            'reserved_beds' => $reservedBeds,
            'beds' => $room->relationLoaded('beds') ? $room->beds->map(fn ($bed): array => [
                'id' => $bed->id,
                'bed_number' => (int) $bed->bed_number,
                'status' => (bool) $bed->is_reserved ? 'reserved' : 'available',
                'is_available' => ! (bool) $bed->is_reserved,
            ])->values()->all() : [],
            'available_beds' => max(0, (int) $room->beds_count - $reservedBeds),
            'has_window' => (bool) $room->has_window,
            'has_balcony' => (bool) $room->has_balcony,
            'has_ac' => (bool) $room->has_ac,
            'has_fan' => (bool) $room->has_fan,
            'has_private_bathroom' => (bool) $room->has_private_bathroom,
            'has_desk' => (bool) $room->has_desk,
            'has_wardrobe' => (bool) $room->has_wardrobe,
            'is_active' => (bool) $room->is_active,
            'notes' => $room->notes,
            'photos' => $room->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'category' => $photo->category,
                'space_label' => $photo->space_label,
                'url' => route('api.v1.company.workspaces.properties.photos.show', [
                    $company->slug,
                    $property->id,
                    $photo->id,
                ]),
            ])->values()->all(),
        ];
    }

    private function syncPropertyRoomTotals(Property $property): void
    {
        $activeRooms = PropertyRoom::query()
            ->where('property_id', $property->id)
            ->where('is_active', true);
        $activeRoomIds = (clone $activeRooms)->select('id');
        $capacity = (int) (clone $activeRooms)->sum('beds_count');
        $minimumRoomPrice = (clone $activeRooms)->min('monthly_price');
        $occupiedBeds = (int) $property->bookings()
            ->where('status', 'approved')
            ->whereNull('occupancy_released_at')
            ->whereIn('room_id', $activeRoomIds)
            ->sum('beds_count');

        $attributes = [
            'rooms_count' => PropertyRoom::query()->where('property_id', $property->id)->count(),
            'availability_status' => $capacity > 0 && $occupiedBeds < $capacity ? 'available' : 'rented',
        ];

        if ($minimumRoomPrice !== null) {
            $attributes['monthly_price'] = $minimumRoomPrice;

            if (! $property->deposit_is_offer) {
                $attributes['deposit_amount'] = $minimumRoomPrice;
            }
        }

        if ($property->property_type === 'student') {
            $attributes['capacity'] = $capacity;
        }

        $property->forceFill($attributes)->save();
    }

    private function returnPropertyToReview(Property $property): void
    {
        if ($property->submitted_at === null) {
            return;
        }

        $property->forceFill([
            'status' => 'pending',
            'is_approved' => false,
            'submitted_at' => now(),
            'rejection_reason' => null,
            'cancellation_reason' => null,
            'cancelled_at' => null,
            'cancelled_by_user_id' => null,
            'reviewed_by_admin_id' => null,
            'reviewed_at' => null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(
        Request $request,
        Company $company,
        User $actor,
        Property $property,
        string $event,
        array $metadata,
    ): void {
        WorkspaceAuditLog::query()->create([
            'company_id' => $company->id,
            'actor_user_id' => $actor->id,
            'subject_user_id' => $property->user_id,
            'event' => $event,
            'metadata' => ['property_id' => $property->id, ...$metadata],
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return $this->teamContext->isPlatformSuperAdmin($user) || $user->can($permission);
    }

    private function ensurePermission(User $user, string $permission): void
    {
        abort_unless($this->hasPermission($user, $permission), Response::HTTP_FORBIDDEN);
    }
}
