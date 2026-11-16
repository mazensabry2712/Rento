<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApprovedUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication is required.',
            ], 401);
        }

        // Business identities are isolated from Flutter. A Business account may
        // access the company dashboard through an active company membership, or
        // the central platform API through an active Platform Membership. The
        // route's Sanctum ability and platform.permission middleware still apply.
        if ($user->role === UserRole::Business) {
            $isCompanyDashboard = $request->is('api/v1/company/*');
            $isPlatformDashboard = $request->is('api/v1/admin/*')
                && $user->platformMembership()
                    ->where('status', 'active')
                    ->exists();

            if (! $isCompanyDashboard && ! $isPlatformDashboard) {
                return response()->json([
                    'success' => false,
                    'code' => 'company_dashboard_only',
                    'message' => 'This account can only access an authorized RENTO dashboard.',
                ], 403);
            }
        }

        if ($user->status === 'pending') {
            return response()->json([
                'success' => false,
                'code' => 'account_pending',
                'message' => 'Your account is awaiting administrator approval.',
                'data' => ['status' => 'pending'],
            ], 403);
        }

        if ($user->status === 'blocked') {
            return response()->json([
                'success' => false,
                'code' => 'account_blocked',
                'message' => 'Your account has been blocked. Contact support.',
                'data' => ['status' => 'blocked'],
            ], 403);
        }

        if ($user->status !== 'approved') {
            return response()->json([
                'success' => false,
                'code' => 'account_unavailable',
                'message' => 'This account is not allowed to access the application.',
            ], 403);
        }

        return $next($request);
    }
}
