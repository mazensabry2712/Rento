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

        if ($user->role !== UserRole::Admin) {
            abort(Response::HTTP_FORBIDDEN);
        }

        if ($user->status !== 'approved') {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'This administrator account is not active.'], 403)
                : redirect()->route('admin.login');
        }

        return $next($request);
    }
}
