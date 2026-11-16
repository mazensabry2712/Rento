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
use App\Services\Workspaces\PlatformWorkspaceMutationGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlatformCompanyController extends Controller
{
    public function __construct(
        private readonly CompanyRoleProvisioner $roleProvisioner,
        private readonly PermissionTeamContext $teamContext,
        private readonly PlatformWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->select([
                'id',
                'name',
                'slug',
                'contact_email',
                'contact_phone',
                'status',
                'created_at',
            ])
            ->withCount('memberships')
            ->latest('id')
            ->paginate(25);

        $actor = $request->user();
        $isSuperAdmin = $this->teamContext->isPlatformSuperAdmin($actor);

        return response()->json([
            'success' => true,
            'data' => $companies,
            'capabilities' => [
                'companies_create' => $isSuperAdmin || $actor->can('platform.companies.create'),
                'companies_suspend' => $isSuperAdmin || $actor->can('platform.companies.suspend'),
                'is_platform_super_admin' => $isSuperAdmin,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        foreach (['name', 'slug', 'contact_email', 'contact_phone'] as $field) {
            if (! is_string($request->input($field))) {
                continue;
            }

            $value = trim($request->input($field));
            if (in_array($field, ['slug', 'contact_email'], true)) {
                $value = mb_strtolower($value);
            } elseif ($field === 'contact_phone' && $value === '') {
                $value = null;
            }

            $request->merge([$field => $value]);
        }

        $managerInput = $request->input('manager');
        if (is_array($managerInput)) {
            foreach (['full_name', 'email', 'phone'] as $field) {
                if (! is_string($managerInput[$field] ?? null)) {
                    continue;
                }

                $value = trim($managerInput[$field]);
                if ($field === 'email') {
                    $value = mb_strtolower($value);
                } elseif ($field === 'phone' && $value === '') {
                    $value = null;
                }

                $managerInput[$field] = $value;
            }

            $request->merge(['manager' => $managerInput]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'slug' => ['required', 'string', 'alpha_dash', 'max:190', Rule::unique('companies', 'slug')],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'manager.full_name' => ['required', 'string', 'min:2', 'max:255'],
            'manager.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'manager.password' => ['required', 'string', 'min:12', 'max:255'],
            'manager.phone' => ['nullable', 'string', 'max:32'],
        ]);

        $company = DB::transaction(function () use ($validated, $request): Company {
            $this->mutationGuard->ensurePermission($request->user(), 'platform.companies.create');

            $company = Company::query()->create([
                'name' => trim($validated['name']),
                'slug' => mb_strtolower($validated['slug']),
                'contact_email' => $validated['contact_email'] ?? null,
                'contact_phone' => $validated['contact_phone'] ?? null,
                'status' => 'active',
                'created_by_user_id' => $request->user()->id,
            ]);

            $manager = User::query()->create([
                'full_name' => trim($validated['manager']['full_name']),
                'email' => mb_strtolower(trim($validated['manager']['email'])),
                'password' => $validated['manager']['password'],
                'role' => UserRole::Business,
                'status' => 'approved',
                'phone' => $validated['manager']['phone'] ?? null,
            ]);

            CompanyMembership::query()->create([
                'company_id' => $company->id,
                'user_id' => $manager->id,
                'created_by_user_id' => $request->user()->id,
                'job_title' => 'مدير الشركة',
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $this->roleProvisioner->provision($company);
            $this->teamContext->runInCompany(
                $company->id,
                fn () => $manager->assignRole('company_manager'),
                $manager,
            );

            WorkspaceAuditLog::query()->create([
                'company_id' => $company->id,
                'actor_user_id' => $request->user()->id,
                'subject_user_id' => $manager->id,
                'event' => 'company.created',
                'metadata' => [
                    'company_slug' => $company->slug,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $company->loadCount('memberships');
        });

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء الشركة ومساحة العمل وحساب مدير الشركة.',
            'data' => [
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'contact_email' => $company->contact_email,
                    'contact_phone' => $company->contact_phone,
                    'status' => $company->status,
                    'memberships_count' => $company->memberships_count,
                    'created_at' => $company->created_at,
                ],
                'manager' => [
                    'full_name' => $validated['manager']['full_name'],
                    'email' => $validated['manager']['email'],
                ],
            ],
        ], 201);
    }

    public function updateStatus(Request $request, Company $company): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        $updatedCompany = DB::transaction(function () use ($company, $validated, $request): Company {
            $this->mutationGuard->ensurePermission($request->user(), 'platform.companies.suspend');

            $lockedCompany = Company::query()
                ->whereKey($company->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $lockedCompany->status;
            $statusChanged = $previousStatus !== $validated['status'];

            $lockedCompany->forceFill(['status' => $validated['status']])->save();

            $invalidatedMemberships = 0;

            if ($statusChanged) {
                // Invalidate only this company's membership abilities. A user
                // who belongs to other active companies can keep using those
                // workspaces with the same token, but this workspace requires
                // a new login after suspension/reactivation.
                $invalidatedMemberships = DB::table('company_memberships')
                    ->where('company_id', $lockedCompany->id)
                    ->increment('access_version');
            }

            WorkspaceAuditLog::query()->create([
                'company_id' => $lockedCompany->id,
                'actor_user_id' => $request->user()->id,
                'event' => 'company.status_changed',
                'metadata' => [
                    'previous_status' => $previousStatus,
                    'status' => $lockedCompany->status,
                    'invalidated_memberships' => $invalidatedMemberships,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $lockedCompany->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة الشركة.', 
            'data' => [
                'company' => [
                    'id' => $updatedCompany->id,
                    'name' => $updatedCompany->name,
                    'slug' => $updatedCompany->slug,
                    'contact_email' => $updatedCompany->contact_email,
                    'contact_phone' => $updatedCompany->contact_phone,
                    'status' => $updatedCompany->status,
                ],
            ],
        ]);
    }
}
