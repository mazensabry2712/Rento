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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlatformCompanyController extends Controller
{
    public function __construct(
        private readonly CompanyRoleProvisioner $roleProvisioner,
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companies = Company::query()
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
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'alpha_dash', 'max:190', Rule::unique('companies', 'slug')],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'manager.full_name' => ['required', 'string', 'max:255'],
            'manager.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'manager.password' => ['required', 'string', 'min:12', 'max:255'],
            'manager.phone' => ['nullable', 'string', 'max:32'],
        ]);

        $company = DB::transaction(function () use ($validated, $request): Company {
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
                    'manager_email' => $manager->email,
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
                'company' => $company,
                'manager' => [
                    'full_name' => $validated['manager']['full_name'],
                    'email' => mb_strtolower(trim($validated['manager']['email'])),
                ],
            ],
        ], 201);
    }

    public function updateStatus(Request $request, Company $company): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        $company->forceFill(['status' => $validated['status']])->save();

        WorkspaceAuditLog::query()->create([
            'company_id' => $company->id,
            'actor_user_id' => $request->user()->id,
            'event' => 'company.status_changed',
            'metadata' => ['status' => $company->status],
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة الشركة.',
            'data' => ['company' => $company->fresh()],
        ]);
    }
}
