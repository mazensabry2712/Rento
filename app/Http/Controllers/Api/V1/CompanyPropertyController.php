<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompanyStorePropertyRequest;
use App\Http\Requests\Api\V1\CompanyUpdatePropertyAvailabilityRequest;
use App\Http\Requests\Api\V1\CompanyUpdatePropertyRequest;
use App\Http\Requests\Api\V1\CompanyUploadPropertyPhotosRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use App\Services\Workspaces\PermissionTeamContext;
use App\Support\PropertyDeposit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CompanyPropertyController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function index(Request $request, Company $company): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.properties.view');

        $properties = Property::query()
            ->where('company_id', $company->id)
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        return PropertyResource::collection($properties)
            ->additional([
                'success' => true,
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                ],
                'capabilities' => [
                    'is_platform_super_admin' => $this->teamContext->isPlatformSuperAdmin($request->user()),
                    'properties_create' => $this->hasPermission($request->user(), 'company.properties.create'),
                    'properties_update' => $this->hasPermission($request->user(), 'company.properties.update'),
                    'properties_delete' => $this->hasPermission($request->user(), 'company.properties.delete'),
                    'properties_submit' => $this->hasPermission($request->user(), 'company.properties.submit'),
                ],
            ])
            ->response();
    }

    public function store(CompanyStorePropertyRequest $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.create');

        $validated = $request->validated();
        $amenityIds = $validated['amenities'] ?? [];
        $deposit = $validated['deposit'] ?? null;
        unset($validated['amenities'], $validated['deposit']);

        $property = DB::transaction(function () use (
            $company,
            $actor,
            $validated,
            $amenityIds,
            $deposit,
            $request,
        ): Property {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.create');

            $lockedCompany = Company::query()
                ->whereKey($company->id)
                ->lockForUpdate()
                ->firstOrFail();

            $primaryOwnerId = $lockedCompany->primary_owner_user_id;

            if ($primaryOwnerId === null) {
                $primaryOwnerId = CompanyMembership::query()
                    ->where('company_id', $lockedCompany->id)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->value('user_id');

                if ($primaryOwnerId !== null) {
                    $lockedCompany->forceFill(['primary_owner_user_id' => $primaryOwnerId])->save();
                }
            }

            $primaryOwner = $primaryOwnerId === null
                ? null
                : User::query()->find($primaryOwnerId);

            abort_unless(
                $primaryOwner instanceof User,
                Response::HTTP_CONFLICT,
                'The company primary account has not been configured.',
            );

            $depositAttributes = PropertyDeposit::toAttributes($deposit);
            $depositAttributes += [
                'deposit_amount' => $validated['monthly_price'] ?? null,
                'deposit_is_offer' => false,
            ];

            $property = $primaryOwner->properties()->create(array_merge(
                $validated,
                $depositAttributes,
            ));

            $property->forceFill([
                'company_id' => $company->id,
                'created_by_user_id' => $actor->id,
            ])->save();

            if ($amenityIds !== []) {
                $property->amenities()->sync($amenityIds);
            }

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $primaryOwner->id,
                'event' => 'company.property_created',
                'metadata' => [
                    'property_id' => $property->id,
                    'property_code' => $property->code,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $property;
        });

        $property->refresh()->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos']);
        $property->loadCount([
            'bookings as approved_bookings_count' => fn ($bookings) => $bookings
                ->where('status', 'approved'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء العقار داخل مساحة الشركة.',
            'data' => [
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                ],
                'property' => new PropertyResource($property),
            ],
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, Company $company, int $property): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.properties.view');

        $property = Property::query()
            ->where('company_id', $company->id)
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->findOrFail($property);

        return response()->json([
            'success' => true,
            'data' => [
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                ],
                'property' => new PropertyResource($property),
            ],
        ]);
    }

    public function submit(Request $request, Company $company, int $property): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.submit');

        $result = DB::transaction(function () use ($request, $company, $actor, $property): Property|JsonResponse {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.submit');

            $record = Property::query()
                ->where('company_id', $company->id)
                ->whereKey($property)
                ->lockForUpdate()
                ->firstOrFail();

            if (! filled($record->address_description) || $record->floor_number === null) {
                throw ValidationException::withMessages([
                    'address_description' => ['The detailed address is required before submitting the property.'],
                    'floor_number' => ['The floor number is required before submitting the property.'],
                ]);
            }

            if ($record->status === 'pending' && $record->submitted_at !== null) {
                return response()->json([
                    'success' => false,
                    'message' => 'هذا العقار قيد المراجعة بالفعل.',
                ], Response::HTTP_CONFLICT);
            }

            $record->forceFill([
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

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $record->user_id,
                'event' => 'company.property_submitted',
                'metadata' => [
                    'property_id' => $record->id,
                    'property_code' => $record->code,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $record;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $result->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos']);
        $result->loadCount([
            'bookings as approved_bookings_count' => fn ($bookings) => $bookings
                ->where('status', 'approved'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم إرسال العقار لمراجعة إدارة RENTO.',
            'data' => [
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                ],
                'property' => new PropertyResource($result),
            ],
        ]);
    }

    public function update(CompanyUpdatePropertyRequest $request, Company $company, int $propertyId): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.update');

        $property = Property::query()
            ->where('company_id', $company->id)
            ->findOrFail($propertyId);
        $validated = $request->validated();
        $amenitiesWereSent = array_key_exists('amenities', $validated);
        $depositWasSent = array_key_exists('deposit', $validated);
        $deposit = $validated['deposit'] ?? null;
        $amenityIds = $validated['amenities'] ?? [];
        unset($validated['amenities'], $validated['deposit']);

        DB::transaction(function () use (
            $request,
            $company,
            $actor,
            $property,
            $validated,
            $amenityIds,
            $amenitiesWereSent,
            $depositWasSent,
            $deposit,
        ): void {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.update');

            Property::query()
                ->where('company_id', $company->id)
                ->whereKey($property->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $property->refresh();
            $originalPropertyType = $property->property_type;
            $hasRoomInventory = $property->rooms()->exists();

            if ($hasRoomInventory) {
                foreach (['monthly_price', 'capacity', 'rooms_count'] as $derivedField) {
                    if (! array_key_exists($derivedField, $validated)) {
                        continue;
                    }

                    $matchesCurrent = match ($derivedField) {
                        'monthly_price' => number_format((float) $validated[$derivedField], 2, '.', '')
                            === number_format((float) $property->monthly_price, 2, '.', ''),
                        default => (int) $validated[$derivedField] === (int) $property->{$derivedField},
                    };

                    if (! $matchesCurrent) {
                        throw ValidationException::withMessages([
                            $derivedField => ['This value is calculated from the room inventory. Update the individual rooms instead.'],
                        ]);
                    }
                }
            }

            $property->fill($validated);

            if ($depositWasSent) {
                $depositAttributes = PropertyDeposit::toAttributes($deposit);

                if (array_key_exists('amount', $deposit ?? [])) {
                    $depositAttributes['deposit_is_offer'] = true;
                } elseif (! $property->deposit_is_offer) {
                    $depositAttributes['deposit_amount'] = $property->monthly_price;
                    $depositAttributes['deposit_is_offer'] = false;
                }

                $property->fill($depositAttributes);
            } elseif (! $property->deposit_is_offer) {
                $property->forceFill(['deposit_amount' => $property->monthly_price]);
            }

            if ($property->property_type === 'tenant') {
                $property->forceFill([
                    'capacity' => null,
                    'housing_type' => null,
                ]);
            }

            $hasActiveBookingRequests = $property->bookings()
                ->whereIn('status', ['pending', 'approved'])
                ->exists();

            if ($hasActiveBookingRequests && $property->property_type !== $originalPropertyType) {
                throw ValidationException::withMessages([
                    'property_type' => ['Property type cannot change while pending or approved booking requests exist.'],
                ]);
            }

            if ($hasRoomInventory) {
                $activeRoomIds = DB::table('property_rooms')
                    ->where('property_id', $property->id)
                    ->where('is_active', true)
                    ->select('id');
                $effectiveCapacity = (int) DB::table('property_rooms')
                    ->where('property_id', $property->id)
                    ->where('is_active', true)
                    ->sum('beds_count');
                $occupiedBeds = (int) $property->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->whereIn('room_id', $activeRoomIds)
                    ->sum('beds_count');
            } else {
                $effectiveCapacity = $property->capacity
                    ?? ($property->property_type === 'tenant' ? 1 : null);
                $occupiedBeds = (int) $property->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->whereNull('room_id')
                    ->sum('beds_count');
            }

            if ($effectiveCapacity !== null && $effectiveCapacity < $occupiedBeds) {
                throw ValidationException::withMessages([
                    'capacity' => ['Total capacity cannot be lower than the number of occupied beds.'],
                ]);
            }

            if ($effectiveCapacity !== null && $effectiveCapacity === $occupiedBeds) {
                $property->forceFill(['availability_status' => 'rented']);
            } elseif (! $hasRoomInventory
                && array_key_exists('capacity', $validated)
                && $effectiveCapacity !== null
                && $effectiveCapacity > $occupiedBeds) {
                $property->forceFill(['availability_status' => 'available']);
            }

            if ($property->submitted_at !== null) {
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
                ]);
            }

            $property->save();

            if ($amenitiesWereSent) {
                $property->amenities()->sync($amenityIds);
            }

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $property->user_id,
                'event' => 'company.property_updated',
                'metadata' => ['property_id' => $property->id, 'property_code' => $property->code],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        $property = Property::query()
            ->where('company_id', $company->id)
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->findOrFail($propertyId);

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث بيانات العقار.',
            'data' => ['property' => new PropertyResource($property)],
        ]);
    }

    public function uploadPhotos(CompanyUploadPropertyPhotosRequest $request, Company $company, int $propertyId): JsonResponse
    {
        $actor = $request->user();
        $property = Property::query()
            ->where('company_id', $company->id)
            ->findOrFail($propertyId);
        $validated = $request->validated();
        $createdPhotos = [];
        $storedPaths = [];
        $incomingPhotoCount = count($request->file('photos', []));

        try {
            DB::transaction(function () use (
                $request,
                $company,
                $actor,
                $property,
                $validated,
                $incomingPhotoCount,
                &$createdPhotos,
                &$storedPaths,
            ): void {
                $this->mutationGuard->lockActiveWorkspace($company, $actor);
                $this->ensurePermission($actor, 'company.properties.update');

                $lockedProperty = Property::query()
                    ->where('company_id', $company->id)
                    ->whereKey($property->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $existingPhotoCount = $lockedProperty->photos()->count();
                if ($existingPhotoCount + $incomingPhotoCount > 30) {
                    throw ValidationException::withMessages([
                        'photos' => ['A property cannot have more than 30 photos in total.'],
                    ]);
                }

                $roomId = $validated['room_id'] ?? null;
                if ($roomId !== null) {
                    $roomExists = $lockedProperty->rooms()
                        ->lockForUpdate()
                        ->whereKey($roomId)
                        ->exists();

                    if (! $roomExists) {
                        throw ValidationException::withMessages([
                            'room_id' => ['The selected room does not belong to this company property.'],
                        ]);
                    }
                }

                foreach ($request->file('photos', []) as $index => $photo) {
                    $path = $photo->store('properties/'.$lockedProperty->id, 'all_photos');

                    if (! is_string($path)) {
                        throw new \RuntimeException('A property photo could not be stored.');
                    }

                    $storedPaths[] = $path;
                    $createdPhotos[] = $lockedProperty->photos()->create([
                        'room_id' => $roomId,
                        'space_label' => $validated['space_label'] ?? null,
                        'category' => $validated['category'],
                        'disk' => 'all_photos',
                        'storage_path' => $path,
                        'sort_order' => $existingPhotoCount + $index,
                        'is_cover' => $existingPhotoCount === 0 && $index === 0,
                    ]);
                }

                $this->sendSubmittedPropertyBackToReview($lockedProperty);

                WorkspaceAuditLog::query()->create([
                    'company_id' => $company->id,
                    'actor_user_id' => $actor->id,
                    'subject_user_id' => $lockedProperty->user_id,
                    'event' => 'company.property_photos_uploaded',
                    'metadata' => [
                        'property_id' => $lockedProperty->id,
                        'room_id' => $roomId,
                        'photo_ids' => collect($createdPhotos)->pluck('id')->all(),
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                    'created_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $storedPath) {
                Storage::disk('all_photos')->delete($storedPath);
            }

            throw $exception;
        }

        $property->refresh();

        return response()->json([
            'success' => true,
            'message' => 'تم رفع صور العقار.',
            'data' => [
                'photos' => collect($createdPhotos)->map(fn (PropertyPhoto $photo): array => [
                    'id' => $photo->id,
                    'category' => $photo->category,
                    'room_id' => $photo->room_id,
                    'space_label' => $photo->space_label,
                    'url' => route('api.v1.company.workspaces.properties.photos.show', [
                        $company->slug,
                        $property->id,
                        $photo->id,
                    ]),
                    'sort_order' => $photo->sort_order,
                    'is_cover' => $photo->is_cover,
                ]),
                'approval_status' => $property->approval_status,
            ],
        ], Response::HTTP_CREATED);
    }

    public function deletePhoto(Request $request, Company $company, int $propertyId, int $photoId): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.update');

        [$disk, $storagePath] = DB::transaction(function () use (
            $request,
            $company,
            $actor,
            $propertyId,
            $photoId,
        ): array {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.update');

            $property = Property::query()
                ->where('company_id', $company->id)
                ->whereKey($propertyId)
                ->lockForUpdate()
                ->firstOrFail();

            $photo = $property->photos()
                ->whereKey($photoId)
                ->lockForUpdate()
                ->firstOrFail();

            $disk = $photo->disk;
            $storagePath = $photo->storage_path;

            $photo->delete();
            $this->sendSubmittedPropertyBackToReview($property);

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $property->user_id,
                'event' => 'company.property_photo_deleted',
                'metadata' => ['property_id' => $property->id, 'photo_id' => $photo->id],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return [$disk, $storagePath];
        });

        Storage::disk($disk)->delete($storagePath);

        $property = Property::query()
            ->where('company_id', $company->id)
            ->findOrFail($propertyId);

        return response()->json([
            'success' => true,
            'message' => 'تم حذف الصورة.',
            'data' => ['approval_status' => $property->approval_status],
        ]);
    }

    public function updateAvailability(
        CompanyUpdatePropertyAvailabilityRequest $request,
        Company $company,
        int $propertyId,
    ): JsonResponse {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.update');
        $validated = $request->validated();

        $result = DB::transaction(function () use (
            $request,
            $company,
            $actor,
            $propertyId,
            $validated,
        ): Property|JsonResponse {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.update');

            $property = Property::query()
                ->where('company_id', $company->id)
                ->whereKey($propertyId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $property->is_approved) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن تغيير التوافر قبل موافقة RENTO على العقار.',
                ], Response::HTTP_CONFLICT);
            }

            if ($validated['availability_status'] === 'available') {
                $hasRoomInventory = $property->rooms()->exists();

                if ($hasRoomInventory) {
                    $activeRoomIds = DB::table('property_rooms')
                        ->where('property_id', $property->id)
                        ->where('is_active', true)
                        ->select('id');
                    $capacity = (int) DB::table('property_rooms')
                        ->where('property_id', $property->id)
                        ->where('is_active', true)
                        ->sum('beds_count');
                    $occupied = (int) $property->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->whereIn('room_id', $activeRoomIds)
                        ->sum('beds_count');
                } else {
                    $capacity = $property->capacity ?? ($property->property_type === 'tenant' ? 1 : null);
                    $occupied = (int) $property->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->whereNull('room_id')
                        ->sum('beds_count');
                }

                if ($capacity !== null && $occupied >= $capacity) {
                    throw ValidationException::withMessages([
                        'availability_status' => ['No available places remain in this property.'],
                    ]);
                }
            }

            $property->update($validated);

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $property->user_id,
                'event' => 'company.property_availability_updated',
                'metadata' => [
                    'property_id' => $property->id,
                    'availability_status' => $property->availability_status,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $property;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $result->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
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
            'data' => ['property' => new PropertyResource($result)],
        ]);
    }

    public function destroy(Request $request, Company $company, int $propertyId): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.delete');

        $photoFiles = DB::transaction(function () use ($request, $company, $actor, $propertyId): array {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.properties.delete');

            $property = Property::query()
                ->where('company_id', $company->id)
                ->with('photos')
                ->whereKey($propertyId)
                ->lockForUpdate()
                ->firstOrFail();

            $photoFiles = $property->photos
                ->map(fn (PropertyPhoto $photo): array => [$photo->disk, $photo->storage_path])
                ->all();

            $property->delete();

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $property->user_id,
                'event' => 'company.property_archived',
                'metadata' => ['property_id' => $property->id, 'property_code' => $property->code],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $photoFiles;
        });

        foreach ($photoFiles as [$disk, $path]) {
            Storage::disk($disk)->delete($path);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم أرشفة العقار.',
        ]);
    }

    private function sendSubmittedPropertyBackToReview(Property $property): void
    {
        if ($property->submitted_at !== null) {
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
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return $this->teamContext->isPlatformSuperAdmin($user)
            || $user->can($permission);
    }

    private function ensurePermission(User $user, string $permission): void
    {
        abort_unless($this->hasPermission($user, $permission), Response::HTTP_FORBIDDEN);
    }
}
