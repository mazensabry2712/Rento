<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformPermission
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication is required.',
            ], 401);
        }

        return $this->teamContext->runInPlatform(function () use ($user, $permission, $next, $request): Response {
            $hasPlatformMembership = $user->platformMembership()
                ->where('status', 'active')
                ->exists();

            abort_unless(
                $hasPlatformMembership
                    && (
                        $this->teamContext->isPlatformSuperAdmin($user)
                        || $user->can($permission)
                    ),
                Response::HTTP_FORBIDDEN,
            );

            return $next($request);
        }, $user);
    }
}
