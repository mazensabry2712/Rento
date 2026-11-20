<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class CompanyAuthController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function login(Request $request): JsonResponse
    {
        foreach (['email', 'workspace_slug'] as $field) {
            if (! is_string($request->input($field))) {
                continue;
            }

            $value = mb_strtolower(trim($request->input($field)));
            if ($field === 'workspace_slug' && $value === '') {
                $value = null;
            }

            $request->merge([$field => $value]);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'workspace_slug' => ['sometimes', 'nullable', 'string', 'max:190', 'regex:/\\A[a-zA-Z0-9][a-zA-Z0-9_-]*\\z/'],
        ]);

        $user = User::query()
            ->where('email', mb_strtolower(trim($validated['email'])))
            ->first();

        if (! $user instanceof User
            || $user->role !== UserRole::Business
            || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['بيانات دخول لوحة الشركة غير صحيحة.'],
            ]);
        }

        if ($user->status !== 'approved') {
            return response()->json([
                'success' => false,
                'code' => 'account_unavailable',
                'message' => 'This account is not allowed to access the company dashboard.',
            ], 403);
        }

        $requestedWorkspaceSlug = isset($validated['workspace_slug'])
            ? mb_strtolower(trim($validated['workspace_slug']))
            : null;

        // Lock company rows first, then memberships, matching the company
        // suspend/reactivate transaction order. This prevents issuing a token
        // with a membership version that became stale during the login race.
        $login = DB::transaction(function () use ($user, $requestedWorkspaceSlug): array {
            $companyIds = CompanyMembership::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->orderBy('company_id')
                ->pluck('company_id')
                ->unique()
                ->values();

            if ($companyIds->isEmpty()) {
                return ['memberships' => collect(), 'token' => null];
            }

            // Retain the locked current-read company rows. Do not eager-load
            // Company after a lock wait: under MySQL REPEATABLE READ that
            // separate non-locking query may see the transaction's older
            // consistent snapshot instead of the just-committed suspension.
            $lockedCompanies = Company::query()
                ->whereIn('id', $companyIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'name', 'slug', 'status'])
                ->keyBy('id');

            $memberships = CompanyMembership::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereIn('company_id', $companyIds)
                ->orderBy('company_id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (CompanyMembership $membership): bool => $lockedCompanies->get($membership->company_id)?->status === 'active')
                ->values();

            $memberships->each(
                fn (CompanyMembership $membership) => $membership->setRelation(
                    'company',
                    $lockedCompanies->get($membership->company_id),
                ),
            );

            if ($memberships->isEmpty()) {
                return ['memberships' => collect(), 'token' => null];
            }

            if ($requestedWorkspaceSlug !== null && ! $memberships->contains(
                fn (CompanyMembership $membership): bool => $membership->company?->slug === $requestedWorkspaceSlug,
            )) {
                throw ValidationException::withMessages([
                    'workspace_slug' => ['بيانات الدخول غير مرتبطة بمساحة العمل المحددة.'],
                ]);
            }

            $abilities = [
                'company-dashboard',
                ...$memberships->map(
                    fn (CompanyMembership $membership): string => 'company-membership-version:'
                        .$membership->id.':'.$membership->access_version,
                )->all(),
            ];

            $token = $user->createToken(
                'rento-company-dashboard',
                $abilities,
                now()->addDays(7),
            );

            $user->forceFill(['last_login_at' => now()])->save();

            return [
                'memberships' => $memberships,
                'token' => $token->plainTextToken,
            ];
        });

        $memberships = $login['memberships'];

        if ($memberships->isEmpty() || ! is_string($login['token'])) {
            return response()->json([
                'success' => false,
                'code' => 'company_workspace_unavailable',
                'message' => 'No active company workspace is available for this account.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Signed in to the company dashboard.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                ],
                'token' => $login['token'],
                'token_type' => 'Bearer',
                'workspaces' => $memberships->map(
                    fn (CompanyMembership $membership): array => $this->presentWorkspace($membership, $user),
                )->values(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function workspaces(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->role === UserRole::Business, 403);

        $memberships = CompanyMembership::query()
            ->with('company:id,name,slug,status')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereHas('company', fn ($query) => $query->where('status', 'active'))
            ->get();

        $token = $user->currentAccessToken();

        $workspaces = $memberships->filter(function (CompanyMembership $membership) use ($token): bool {
            if (! $token instanceof PersonalAccessToken) {
                return false;
            }

            $ability = 'company-membership-version:'.$membership->id.':'.$membership->access_version;

            return in_array('company-dashboard', $token->abilities, true)
                && in_array($ability, $token->abilities, true);
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'workspaces' => $workspaces->map(
                    fn (CompanyMembership $membership): array => $this->presentWorkspace($membership, $user),
                )->values(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentWorkspace(CompanyMembership $membership, User $user): array
    {
        $company = $membership->company;

        $capabilities = $this->teamContext->runInCompany(
            (int) $company->id,
            fn (): array => [
                'staff_view' => $user->can('company.staff.view'),
                'staff_create' => $user->can('company.staff.create'),
                'permissions_delegate' => $user->can('company.staff.permissions.delegate'),
                'staff_suspend' => $user->can('company.staff.suspend'),
                'properties_view' => $user->can('company.properties.view'),
                'properties_create' => $user->can('company.properties.create'),
                'properties_update' => $user->can('company.properties.update'),
                'properties_delete' => $user->can('company.properties.delete'),
                'properties_submit' => $user->can('company.properties.submit'),
                'bookings_view' => $user->can('company.bookings.view'),
                'bookings_respond' => $user->can('company.bookings.respond'),
                'bookings_view_tenant_contact' => $user->can('company.bookings.view_tenant_contact'),
                'settings_view' => $user->can('company.settings.view'),
                'settings_update' => $user->can('company.settings.update'),
                'audit_view' => $user->can('company.audit.view'),
            ],
            $user,
        );

        return [
            'id' => $company->id,
            'name' => $company->name,
            'slug' => $company->slug,
            'membership_id' => $membership->id,
            'user_id' => $user->id,
            'capabilities' => $capabilities,
        ];
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Signed out from the company dashboard.',
        ]);
    }
}
