<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminWebAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        if ($user === null) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Authentication is required.'], 401)
                : redirect()->route('admin.login');
        }

        if ($user->status !== 'approved') {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'This administrator account is not active.'], 403)
                : redirect()->route('admin.login');
        }

        if ($user->role === UserRole::Admin) {
            return $next($request);
        }

        // Preserve the administrator-area authorization contract: ordinary
        // authenticated roles receive 403, not a guest-style login redirect.
        abort_unless($user->role === UserRole::Business, Response::HTTP_FORBIDDEN);

        $platformMembership = $user->platformMembership()
            ->where('status', 'active')
            ->first();
        $isPlatformStaff = $platformMembership !== null
            && (int) $request->session()->get('platform_membership_access_version', 0)
                === (int) $platformMembership->access_version;

        if (! $isPlatformStaff) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Platform access has been revoked.'], 403)
                : redirect()->route('admin.login');
        }

        // Business platform accounts may only access the central workspace pages.
        // Existing operational admin APIs continue to require role:admin.
        abort_unless($request->is(
            'admin/session/token',
            'admin/session/logout',
            'admin/session/me',
            'admin/companies',
            'admin/platform-staff',
            'admin/platform-audit',
        ), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
