<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\Workspaces\CompanyRoleProvisioner;
use App\Services\Workspaces\PermissionTeamContext;
use App\Support\WorkspacePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class CompanyStaffController extends Controller
{
    public function __construct(
        private readonly CompanyRoleProvisioner $roleProvisioner,
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function index(Request $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        $isPlatformSuperAdmin = $this->teamContext->isPlatformSuperAdmin($actor);
        $this->ensurePermission($actor, 'company.staff.view');

        $staff = CompanyMembership::query()
            ->with('user:id,full_name,email,phone,status')
            ->where('company_id', $company->id)
            ->latest('id')
            ->paginate(25);

        $items = $staff->getCollection()->map(function (CompanyMembership $membership): array {
            return [
                'membership_id' => $membership->id,
                'user' => $membership->user,
                'job_title' => $membership->job_title,
                'status' => $membership->status,
                'joined_at' => $membership->joined_at,
                'permissions' => $membership->user->getAllPermissions()->pluck('name')->values(),
                'roles' => $membership->user->getRoleNames()->values(),
            ];
        });

        $availablePermissions = $isPlatformSuperAdmin
            ? WorkspacePermissions::COMPANY
            : array_values(array_unique(
                $actor->getAllPermissions()
                    ->pluck('name')
                    ->filter(fn (string $name): bool => str_starts_with($name, 'company.'))
                    ->values()
                    ->all(),
            ));

        return response()->json([
            'success' => true,
            'data' => [
                'staff' => $items,
                'permissions_catalog' => array_values($availablePermissions),
                'capabilities' => [
                    'staff_view' => true,
                    'staff_create' => $isPlatformSuperAdmin || $actor->can('company.staff.create'),
                    'permissions_delegate' => $isPlatformSuperAdmin || $actor->can('company.staff.permissions.delegate'),
                    'staff_suspend' => $isPlatformSuperAdmin || $actor->can('company.staff.suspend'),
                    'properties_view' => $isPlatformSuperAdmin || $actor->can('company.properties.view'),
                    'bookings_view' => $isPlatformSuperAdmin || $actor->can('company.bookings.view'),
                    'settings_view' => $isPlatformSuperAdmin || $actor->can('company.settings.view'),
                    'settings_update' => $isPlatformSuperAdmin || $actor->can('company.settings.update'),
                    'audit_view' => $isPlatformSuperAdmin || $actor->can('company.audit.view'),
                    'is_platform_super_admin' => $isPlatformSuperAdmin,
                ],
                'meta' => [
                    'current_page' => $staff->currentPage(),
                    'last_page' => $staff->lastPage(),
                    'per_page' => $staff->perPage(),
                    'total' => $staff->total(),
                ],
            ],
        ]);
    }

    public function store(Request $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.staff.create');

        foreach (['full_name', 'email', 'phone', 'job_title'] as $field) {
            if (! is_string($request->input($field))) {
                continue;
            }

            $value = trim($request->input($field));
            if ($field === 'email') {
                $value = mb_strtolower($value);
            } elseif (in_array($field, ['phone', 'job_title'], true) && $value === '') {
                $value = null;
            }

            $request->merge([$field => $value]);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'permissions' => ['sometimes', 'array', 'max:100'],
            'permissions.*' => ['string', 'distinct', Rule::in(WorkspacePermissions::COMPANY)],
        ]);

        $permissions = array_values(array_unique($validated['permissions'] ?? []));
        $this->ensureCanDelegate($actor, $permissions, $company);

        $membership = DB::transaction(function () use ($validated, $permissions, $company, $actor, $request): CompanyMembership {
            $this->ensureActorMembershipIsCurrent($actor, $company);
            $this->ensurePermission($actor, 'company.staff.create');
            $this->ensureCanDelegate($actor, $permissions, $company);

            $staffUser = User::query()->create([
                'full_name' => trim($validated['full_name']),
                'email' => mb_strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'role' => UserRole::Business,
                'status' => 'approved',
                'phone' => $validated['phone'] ?? null,
            ]);

            $membership = CompanyMembership::query()->create([
                'company_id' => $company->id,
                'user_id' => $staffUser->id,
                'created_by_user_id' => $actor->id,
                'job_title' => $validated['job_title'] ?? null,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $this->roleProvisioner->provision($company);
            $this->teamContext->runInCompany($company->id, function () use ($staffUser, $permissions): void {
                $staffUser->assignRole('company_staff');

                if ($permissions !== []) {
                    $staffUser->syncPermissions($permissions);
                }
            }, $staffUser);

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $actor->id,
                'subject_user_id' => $staffUser->id,
                'event' => 'company.staff_created',
                'metadata' => ['permissions' => $permissions],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $membership->load('user:id,full_name,email,phone,status');
        });

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء حساب الموظف وإضافته إلى مساحة الشركة.',
            'data' => ['membership' => $membership],
        ], 201);
    }

    public function updatePermissions(Request $request, Company $company, int $membership): JsonResponse
    {
        $actor = $request->user();

        $validated = $request->validate([
            'permissions' => ['present', 'array', 'max:100'],
            'permissions.*' => ['string', 'distinct', Rule::in(WorkspacePermissions::COMPANY)],
        ]);

        $permissions = array_values(array_unique($validated['permissions']));

        try {
            DB::transaction(function () use (
                $request,
                $company,
                $membership,
                $actor,
                $permissions,
            ): void {
                $this->ensureActorMembershipIsCurrent($actor, $company);

                $target = CompanyMembership::query()
                    ->with('user')
                    ->where('company_id', $company->id)
                    ->whereKey($membership)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_if($target->user_id === $actor->id, 403);
                abort_if(
                    $this->teamContext->runInCompany(
                        $company->id,
                        fn (): bool => $target->user->hasRole('company_manager'),
                        $target->user,
                    ),
                    403,
                );

                // Re-check the actor's authority inside the same transaction as
                // the permission change and its audit entry.
                $this->ensurePermission($actor, 'company.staff.permissions.delegate');
                $this->ensureCanDelegate($actor, $permissions, $company);

                $this->roleProvisioner->provision($company);

                $this->teamContext->runInCompany(
                    $company->id,
                    fn () => $target->user->syncPermissions($permissions),
                    $target->user,
                );

                $this->audit($request, $company, $actor, $target->user, 'company.staff_permissions_updated', [
                    'permissions' => $permissions,
                ]);
            });
        } catch (Throwable $exception) {
            // syncPermissions may flush Spatie's in-memory cache before a later
            // audit/DB failure rolls back the transaction.
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث صلاحيات الموظف.',
            'data' => ['permissions' => $permissions],
        ]);
    }

    public function updateStatus(Request $request, Company $company, int $membership): JsonResponse
    {
        $actor = $request->user();

        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended'],
        ]);

        $updatedMembership = DB::transaction(function () use (
            $request,
            $company,
            $actor,
            $membership,
            $validated,
        ): CompanyMembership {
            $this->ensureActorMembershipIsCurrent($actor, $company);
            $this->ensurePermission($actor, 'company.staff.suspend');

            $target = CompanyMembership::query()
                ->with('user')
                ->where('company_id', $company->id)
                ->whereKey($membership)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($target->user_id === $actor->id, 403);
            abort_if(
                $this->teamContext->runInCompany(
                    $company->id,
                    fn (): bool => $target->user->hasRole('company_manager'),
                    $target->user,
                ),
                403,
            );

            $statusChanged = $target->status !== $validated['status'];

            $target->forceFill([
                'status' => $validated['status'],
                'access_version' => (int) $target->access_version + ($statusChanged ? 1 : 0),
            ])->save();

            $this->audit($request, $company, $actor, $target->user, 'company.staff_status_changed', [
                'status' => $target->status,
                'access_version' => $target->access_version,
            ]);

            return $target->fresh()->load('user:id,full_name,email,phone,status');
        });

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة وصول الموظف.',
            'data' => ['membership' => $updatedMembership],
        ]);
    }

    private function ensureActorMembershipIsCurrent(User $actor, Company $company): void
    {
        abort_unless(
            User::query()->whereKey($actor->id)->where('status', 'approved')->exists(),
            403,
        );

        if ($this->teamContext->isPlatformSuperAdmin($actor)) {
            return;
        }

        // Keep the same lock order as company suspension and login:
        // company row first, then membership rows.
        $lockedCompany = Company::query()
            ->whereKey($company->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        abort_unless($lockedCompany instanceof Company, 403);

        $membership = CompanyMembership::query()
            ->where('company_id', $company->id)
            ->where('user_id', $actor->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        $token = $actor->currentAccessToken();
        $membershipAbility = $membership instanceof CompanyMembership
            ? 'company-membership-version:'.$membership->id.':'.$membership->access_version
            : null;

        abort_unless(
            $membership instanceof CompanyMembership
                && $token instanceof PersonalAccessToken
                && in_array('company-dashboard', $token->abilities, true)
                && $membershipAbility !== null
                && in_array($membershipAbility, $token->abilities, true),
            403,
        );
    }


    private function ensurePermission(User $user, string $permission): void
    {
        if ($this->teamContext->isPlatformSuperAdmin($user)) {
            return;
        }

        abort_unless($user->can($permission), 403);
    }

    /** @param list<string> $permissions */
    private function ensureCanDelegate(User $actor, array $permissions, Company $company): void
    {
        if ($permissions === [] || $this->teamContext->isPlatformSuperAdmin($actor)) {
            return;
        }

        abort_unless($actor->can('company.staff.permissions.delegate'), 403);

        foreach ($permissions as $permission) {
            $canDelegate = $actor->can($permission);

            if (! $canDelegate) {
                throw ValidationException::withMessages([
                    'permissions' => ['لا يمكنك تفويض صلاحية غير ممنوحة لك.'],
                ]);
            }
        }
    }

    /** @param array<string, mixed> $metadata */
    private function audit(
        Request $request,
        Company $company,
        User $actor,
        User $subject,
        string $event,
        array $metadata,
    ): void {
        WorkspaceAuditLog::query()->create([
            'company_id' => $company->id,
            'actor_user_id' => $actor->id,
            'subject_user_id' => $subject->id,
            'event' => $event,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);
    }
}
