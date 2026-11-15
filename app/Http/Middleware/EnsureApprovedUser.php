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

        // Business accounts are isolated from the Flutter API. Only the
        // company dashboard route family accepts company-only identities.
        if ($user->role === UserRole::Business && ! $request->is('api/v1/company/*')) {
            return response()->json([
                'success' => false,
                'code' => 'company_dashboard_only',
                'message' => 'This account can only access the company dashboard.',
            ], 403);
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
