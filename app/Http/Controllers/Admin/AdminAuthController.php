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

        if ($user !== null && $user->role === UserRole::Admin && $user->status === 'approved') {
            return redirect()->route('admin.dashboard');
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
            'role' => UserRole::Admin->value,
            'status' => 'approved',
        ];

        if (! Auth::guard('web')->attempt($credentials, (bool) ($validated['remember'] ?? false))) {
            throw ValidationException::withMessages([
                'email' => ['بيانات الدخول غير صحيحة أو الحساب غير مصرح له بالدخول.'],
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user('web');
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

    private function createDashboardToken(User $user, int $lifetimeDays): string
    {
        return $user->createToken(
            'rento-admin-dashboard',
            ['*'],
            now()->addDays($lifetimeDays),
        )->plainTextToken;
    }

    public function show(Request $request, PermissionTeamContext $teamContext): JsonResponse
    {
        $user = $request->user('web');

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'is_platform_super_admin' => $teamContext->isPlatformSuperAdmin($user),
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
