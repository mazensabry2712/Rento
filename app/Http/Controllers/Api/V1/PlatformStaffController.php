<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\PlatformMembership;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\Workspaces\PermissionTeamContext;
use App\Services\Workspaces\PlatformRoleProvisioner;
use App\Services\Workspaces\PlatformWorkspaceMutationGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformStaffController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
        private readonly PlatformRoleProvisioner $roleProvisioner,
        private readonly PlatformWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function index(): JsonResponse
    {
        $memberships = PlatformMembership::query()
            ->with('user:id,full_name,email,phone,status,role')
            ->whereHas('user', fn ($query) => $query->where('role', UserRole::Business->value))
            ->orderByDesc('id')
            ->paginate(25);

        $items = $memberships->getCollection()->map(
            fn (PlatformMembership $membership): array => $this->present($membership),
        )->values();

        return response()->json([
            'success' => true,
            'data' => [
                'staff' => $items,
                'roles' => collect($this->roleProvisioner->definitions())
                    ->map(fn (array $definition, string $key): array => [
                        'key' => $key,
                        'label' => $definition['label'],
                        'description' => $definition['description'],
                        'permissions' => $definition['permissions'],
                    ])
                    ->values(),
                'meta' => [
                    'current_page' => $memberships->currentPage(),
                    'last_page' => $memberships->lastPage(),
                    'per_page' => $memberships->perPage(),
                    'total' => $memberships->total(),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        foreach (['full_name', 'email', 'phone'] as $field) {
            if (! is_string($request->input($field))) {
                continue;
            }

            $value = trim($request->input($field));
            if ($field === 'email') {
                $value = mb_strtolower($value);
            } elseif ($field === 'phone' && $value === '') {
                $value = null;
            }

            $request->merge([$field => $value]);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role_key' => ['required', Rule::in(array_keys($this->roleProvisioner->definitions()))],
        ]);

        $membership = DB::transaction(function () use ($validated, $request): PlatformMembership {
            $this->mutationGuard->ensurePermission($request->user(), 'platform.permissions.manage');
            $role = $this->roleProvisioner->provision($validated['role_key']);

            $staff = User::query()->create([
                'full_name' => trim($validated['full_name']),
                'email' => mb_strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'phone' => isset($validated['phone']) ? trim($validated['phone']) : null,
                'role' => UserRole::Business,
                'status' => 'approved',
            ]);

            $membership = PlatformMembership::query()->create([
                'user_id' => $staff->id,
                'granted_by_user_id' => $request->user()->id,
                'status' => 'active',
                'granted_at' => now(),
            ]);

            $this->teamContext->runInPlatform(
                fn () => $staff->syncRoles([$role]),
                $staff,
            );

            $this->writeAudit(
                $request,
                $staff,
                'platform.staff_created',
                ['role_key' => $validated['role_key']],
            );

            return $membership->load('user:id,full_name,email,phone,status,role');
        });

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء حساب موظف المنصة.',
            'data' => ['staff' => $this->present($membership)],
        ], 201);
    }

    public function updateRole(Request $request, PlatformMembership $membership): JsonResponse
    {
        $membership->load('user');
        $this->ensureManageable($membership, $request);

        $validated = $request->validate([
            'role_key' => ['required', Rule::in(array_keys($this->roleProvisioner->definitions()))],
        ]);

        $updatedMembership = DB::transaction(function () use ($membership, $validated, $request): PlatformMembership {
            $this->mutationGuard->ensurePermission($request->user(), 'platform.permissions.manage');

            $lockedMembership = PlatformMembership::query()
                ->with('user')
                ->whereKey($membership->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureManageable($lockedMembership, $request);
            $role = $this->roleProvisioner->provision($validated['role_key']);

            $this->teamContext->runInPlatform(
                fn () => $lockedMembership->user->syncRoles([$role]),
                $lockedMembership->user,
            );

            $this->writeAudit(
                $request,
                $lockedMembership->user,
                'platform.staff_role_changed',
                ['role_key' => $validated['role_key']],
            );

            return $lockedMembership->fresh()->load('user');
        });

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث دور موظف المنصة.',
            'data' => ['staff' => $this->present($updatedMembership)],
        ]);
    }

    public function updateStatus(Request $request, PlatformMembership $membership): JsonResponse
    {
        $membership->load('user');
        $this->ensureManageable($membership, $request);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        if ($membership->user_id === $request->user()->id) {
            throw ValidationException::withMessages([
                'status' => ['لا يمكنك إيقاف عضوية المنصة الخاصة بحسابك.'],
            ]);
        }

        DB::transaction(function () use ($membership, $validated, $request): void {
            $this->mutationGuard->ensurePermission($request->user(), 'platform.permissions.manage');

            $lockedMembership = PlatformMembership::query()
                ->with('user')
                ->whereKey($membership->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureManageable($lockedMembership, $request);

            $statusChanged = $lockedMembership->status !== $validated['status'];

            $lockedMembership->forceFill([
                'status' => $validated['status'],
                'access_version' => (int) $lockedMembership->access_version + ($statusChanged ? 1 : 0),
                'revoked_by_user_id' => $validated['status'] === 'suspended'
                    ? $request->user()->id
                    : null,
                'revoked_at' => $validated['status'] === 'suspended' ? now() : null,
            ])->save();

            if ($validated['status'] === 'suspended') {
                $lockedMembership->user->tokens()
                    ->where('name', 'rento-admin-dashboard')
                    ->delete();
            }

            $this->writeAudit(
                $request,
                $lockedMembership->user,
                'platform.staff_status_changed',
                [
                    'status' => $validated['status'],
                    'access_version' => $lockedMembership->access_version,
                ],
            );
        });

        return response()->json([
            'success' => true,
            'message' => $validated['status'] === 'active'
                ? 'تمت إعادة تفعيل موظف المنصة.'
                : 'تم إيقاف وصول موظف المنصة.',
            'data' => ['staff' => $this->present($membership->fresh()->load('user'))],
        ]);
    }

    private function ensureManageable(PlatformMembership $membership, Request $request): void
    {
        abort_unless($membership->user instanceof User, 404);
        abort_unless($membership->user->role === UserRole::Business, 422);
        abort_unless($membership->user_id !== $request->user()->id, 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PlatformMembership $membership): array
    {
        $user = $membership->user;
        $roleName = $this->teamContext->runInPlatform(
            fn (): ?string => $user->getRoleNames()->first(),
            $user,
        );

        $roleKey = $roleName !== null && str_starts_with($roleName, 'platform_')
            ? substr($roleName, strlen('platform_'))
            : null;

        return [
            'id' => $membership->id,
            'status' => $membership->status,
            'granted_at' => $membership->granted_at,
            'user' => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status,
            ],
            'role_key' => $roleKey,
            'role_label' => $roleKey !== null
                ? ($this->roleProvisioner->definitions()[$roleKey]['label'] ?? 'غير محدد')
                : 'غير محدد',
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function writeAudit(
        Request $request,
        User $subject,
        string $event,
        array $metadata,
    ): void {
        WorkspaceAuditLog::query()->create([
            'company_id' => null,
            'actor_user_id' => $request->user()->id,
            'subject_user_id' => $subject->id,
            'event' => $event,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);
    }
}
