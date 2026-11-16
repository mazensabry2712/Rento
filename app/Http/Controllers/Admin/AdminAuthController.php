<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function create(Request $request): RedirectResponse|View
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        if ($user !== null && $user->status === 'approved') {
            if ($user->role === UserRole::Admin) {
                return redirect()->route('admin.dashboard');
            }

            if ($this->isPlatformStaff($user)) {
                return redirect('/admin/companies');
            }
        }

        if ($user !== null) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return view('admin.app');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $credentials = [
            'email' => mb_strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'status' => 'approved',
        ];

        if (! Auth::guard('web')->attempt($credentials, (bool) ($validated['remember'] ?? false))) {
            throw ValidationException::withMessages([
                'email' => ['بيانات الدخول غير صحيحة أو الحساب غير مصرح له بالدخول.'],
            ]);
        }

        $user = $request->user('web');

        if (! $user instanceof User
            || ($user->role !== UserRole::Admin && ! $this->isPlatformStaff($user))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => ['بيانات الدخول غير صحيحة أو الحساب غير مصرح له بالدخول.'],
            ]);
        }

        $request->session()->regenerate();

        if ($user->role === UserRole::Business) {
            $membership = $user->platformMembership()
                ->where('status', 'active')
                ->firstOrFail();

            $request->session()->put(
                'platform_membership_access_version',
                (int) $membership->access_version,
            );
        } else {
            $request->session()->forget('platform_membership_access_version');
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $this->createDashboardToken(
            $user,
            (bool) ($validated['remember'] ?? false) ? 30 : 7,
        );

        return response()->json([
            'success' => true,
            'message' => 'تم تسجيل الدخول بنجاح.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'redirect_to' => $user->role === UserRole::Business ? '/admin/companies' : '/admin',
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function refreshToken(Request $request): JsonResponse
    {
        $user = $request->user('web');

        abort_unless($user instanceof User, 401);

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $this->createDashboardToken($user, 7),
                'token_type' => 'Bearer',
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    private function isPlatformStaff(User $user): bool
    {
        return $user->role === UserRole::Business
            && $user->status === 'approved'
            && $user->platformMembership()->where('status', 'active')->exists();
    }

    private function createDashboardToken(User $user, int $lifetimeDays): string
    {
        $abilities = ['*'];

        if ($user->role === UserRole::Business) {
            $membership = $user->platformMembership()
                ->where('status', 'active')
                ->firstOrFail();

            $abilities = [
                'platform-dashboard',
                'platform-membership-version:'.$membership->access_version,
            ];
        }

        return $user->createToken(
            'rento-admin-dashboard',
            $abilities,
            now()->addDays($lifetimeDays),
        )->plainTextToken;
    }

    public function show(Request $request, PermissionTeamContext $teamContext): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);

        $isSuperAdmin = $teamContext->isPlatformSuperAdmin($user);
        $canViewCompanies = $isSuperAdmin || $teamContext->runInPlatform(
            fn (): bool => $user->can('platform.companies.view'),
            $user,
        );
        $canViewAudit = $isSuperAdmin || $teamContext->runInPlatform(
            fn (): bool => $user->can('platform.audit.view'),
            $user,
        );

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'is_platform_super_admin' => $isSuperAdmin,
                    'can_access_platform' => $canViewCompanies,
                    'can_manage_platform_staff' => $isSuperAdmin,
                    'can_view_platform_audit' => $canViewAudit,
                ],
            ],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $admin = $request->user('web');

        if ($admin instanceof User) {
            $admin->tokens()
                ->where('name', 'rento-admin-dashboard')
                ->delete();
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true, 'message' => 'تم تسجيل الخروج بنجاح.']);
    }
}
