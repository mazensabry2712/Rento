<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CompanyBookingResource;
use App\Models\Booking;
use App\Models\Company;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompanyBookingController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function index(Request $request, Company $company): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.bookings.view');

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
            'property_id' => ['sometimes', 'integer'],
        ]);

        $bookings = Booking::query()
            ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
            ->when(
                isset($validated['status']),
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                isset($validated['property_id']),
                fn (Builder $query) => $query->where('property_id', $validated['property_id']),
            )
            ->with(['tenant.studentProfile', 'property', 'room'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return CompanyBookingResource::collection($bookings)
            ->additional([
                'success' => true,
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                ],
                'capabilities' => [
                    'is_platform_super_admin' => $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true,
                    'bookings_respond' => $this->hasPermission($request->user(), 'company.bookings.respond'),
                    'bookings_view_tenant_contact' => $this->canViewTenantContact($request, $request->user()),
                ],
            ])
            ->response();
    }

    public function show(Request $request, Company $company, int $booking): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.bookings.view');

        $booking = Booking::query()
            ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
            ->with(['tenant.studentProfile', 'property', 'room'])
            ->findOrFail($booking);

        return response()->json([
            'success' => true,
            'data' => [
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                ],
                'booking' => new CompanyBookingResource($booking),
            ],
        ]);
    }

    public function approve(Request $request, Company $company, int $booking): JsonResponse
    {
        return $this->changeStatus($request, $company, $booking, 'approved');
    }

    public function reject(Request $request, Company $company, int $booking): JsonResponse
    {
        return $this->changeStatus($request, $company, $booking, 'rejected');
    }

    private function changeStatus(Request $request, Company $company, int $bookingId, string $status): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.bookings.respond');

        $booking = DB::transaction(function () use ($request, $company, $bookingId, $status): Booking {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');

            $booking = Booking::query()
                ->whereKey($bookingId)
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== 'pending') {
                throw new ConflictHttpException('Only pending booking requests can be approved or rejected.');
            }

            $property = null;
            $approvedBookingsCount = 0;

            if ($status === 'approved') {
                $property = $booking->property()->lockForUpdate()->firstOrFail();

                if ($property->availability_status !== 'available') {
                    throw new ConflictHttpException('This property is no longer available.');
                }

                if ($property->property_type === 'student') {
                    if ($booking->tenant?->role !== UserRole::Student
                        || ! in_array($booking->tenant?->gender, ['male', 'female'], true)) {
                        throw new ConflictHttpException('Only a student account with a verified gender can occupy student housing.');
                    }

                    $expectedHousingType = $booking->tenant->gender === 'male' ? 'boys' : 'girls';
                    if ($property->housing_type !== $expectedHousingType) {
                        throw new ConflictHttpException('The requester does not match this student housing audience.');
                    }
                }

                $alreadyApprovedForRequester = $property->bookings()
                    ->where('tenant_id', $booking->tenant_id)
                    ->where('status', 'approved')
                    ->exists();

                if ($alreadyApprovedForRequester) {
                    throw new ConflictHttpException('This requester already occupies a place in this property.');
                }

                if ($booking->room_id !== null) {
                    $room = $property->rooms()->whereKey($booking->room_id)->lockForUpdate()->firstOrFail();
                    if (! $room->is_active) {
                        throw new ConflictHttpException('The selected room is no longer available.');
                    }

                    $occupiedBeds = (int) $room->bookings()
                        ->where('status', 'approved')
                        ->sum('beds_count');

                    if ($room->pricing_unit === 'room' && $occupiedBeds > 0) {
                        throw new ConflictHttpException('This room has already been booked.');
                    }

                    if ($occupiedBeds + (int) $booking->beds_count > (int) $room->beds_count) {
                        throw new ConflictHttpException('The selected room no longer has enough available beds.');
                    }
                } else {
                    if ($property->rooms()->where('is_active', true)->exists()) {
                        throw new ConflictHttpException('This property now uses room-based booking. Cancel this request and select a room.');
                    }

                    $effectiveCapacity = $property->capacity ?? ($property->property_type === 'tenant' ? 1 : null);
                    $occupiedBeds = (int) $property->bookings()
                        ->where('status', 'approved')
                        ->sum('beds_count');

                    if ($effectiveCapacity !== null && $occupiedBeds + (int) $booking->beds_count > $effectiveCapacity) {
                        throw new ConflictHttpException('No available places remain in this property.');
                    }
                }
            }

            $booking->forceFill(['status' => $status])->save();

            if ($property !== null && $booking->room_id !== null) {
                $activeRooms = $property->rooms()->where('is_active', true);
                $capacity = (int) (clone $activeRooms)->sum('beds_count');
                $occupied = (int) $property->bookings()
                    ->where('status', 'approved')
                    ->whereIn('room_id', (clone $activeRooms)->select('id'))
                    ->sum('beds_count');

                $property->forceFill([
                    'availability_status' => $capacity > 0 && $occupied < $capacity
                        ? 'available'
                        : 'rented',
                ])->save();
            } elseif ($property !== null) {
                $effectiveCapacity = $property->capacity ?? ($property->property_type === 'tenant' ? 1 : null);
                $occupied = (int) $property->bookings()
                    ->where('status', 'approved')
                    ->sum('beds_count');

                if ($effectiveCapacity !== null && $occupied >= $effectiveCapacity) {
                    $property->forceFill(['availability_status' => 'rented'])->save();
                }
            }

            return $booking->load(['tenant.studentProfile', 'property']);
        });

        if ($booking->tenant !== null) {
            $approved = $status === 'approved';

            app(NotificationDispatcher::class)->send(
                $booking->tenant,
                $approved ? 'booking_approved' : 'booking_rejected',
                $approved ? 'تم قبول طلب الحجز' : 'تم رفض طلب الحجز',
                $approved
                    ? 'تمت الموافقة على طلب حجزك للعقار «'.$booking->property->title.'».'
                    : 'تم رفض طلب حجزك للعقار «'.$booking->property->title.'».',
                [
                    'booking_id' => (string) $booking->id,
                    'property_id' => (string) $booking->property_id,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => $status === 'approved'
                ? 'Booking request approved successfully.'
                : 'Booking request rejected successfully.',
            'data' => [
                'booking' => new CompanyBookingResource($booking),
            ],
        ]);
    }

    private function canViewTenantContact(Request $request, User $user): bool
    {
        return $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true
            || $user->can('company.bookings.view_tenant_contact');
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
