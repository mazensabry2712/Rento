<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompanyStorePropertyRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Property;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\Workspaces\PermissionTeamContext;
use App\Support\PropertyDeposit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CompanyPropertyController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function index(Request $request, Company $company): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.properties.view');

        $properties = Property::query()
            ->where('company_id', $company->id)
            ->with(['owner', 'photos', 'amenities'])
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
            ])
            ->response();
    }

    public function store(CompanyStorePropertyRequest $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.properties.create');

        $primaryOwnerId = $company->primary_owner_user_id;

        if ($primaryOwnerId === null) {
            $primaryOwnerId = CompanyMembership::query()
                ->where('company_id', $company->id)
                ->orderBy('id')
                ->value('user_id');

            if ($primaryOwnerId !== null) {
                DB::table('companies')
                    ->where('id', $company->id)
                    ->whereNull('primary_owner_user_id')
                    ->update(['primary_owner_user_id' => $primaryOwnerId]);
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

        $validated = $request->validated();
        $amenityIds = $validated['amenities'] ?? [];
        $deposit = $validated['deposit'] ?? null;
        unset($validated['amenities'], $validated['deposit']);

        $property = DB::transaction(function () use (
            $company,
            $actor,
            $primaryOwner,
            $validated,
            $amenityIds,
            $deposit,
            $request,
        ): Property {
            $property = $primaryOwner->properties()->create(array_merge(
                $validated,
                PropertyDeposit::toAttributes($deposit),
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

        $property->refresh()->load(['owner', 'photos', 'amenities']);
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
            ->with(['owner', 'photos', 'amenities'])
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

        $property = Property::query()
            ->where('company_id', $company->id)
            ->findOrFail($property);

        if ($property->status === 'pending' && $property->submitted_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'هذا العقار قيد المراجعة بالفعل.',
            ], Response::HTTP_CONFLICT);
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

        WorkspaceAuditLog::query()->create([
            'company_id' => $company->id,
            'actor_user_id' => $actor->id,
            'subject_user_id' => $property->user_id,
            'event' => 'company.property_submitted',
            'metadata' => [
                'property_id' => $property->id,
                'property_code' => $property->code,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        $property->load(['owner', 'photos', 'amenities']);
        $property->loadCount([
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
                'property' => new PropertyResource($property),
            ],
        ]);
    }

    private function ensurePermission(User $user, string $permission): void
    {
        if ($this->teamContext->isPlatformSuperAdmin($user)) {
            return;
        }

        abort_unless($user->can($permission), Response::HTTP_FORBIDDEN);
    }
}
