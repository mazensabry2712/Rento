<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Closure;
use Laravel\Sanctum\PersonalAccessToken;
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
            $membership = $user->platformMembership()
                ->where('status', 'active')
                ->first();

            $hasCurrentMembershipToken = true;

            if ($user->role === UserRole::Business) {
                $token = $user->currentAccessToken();
                $versionAbility = $membership === null
                    ? null
                    : 'platform-membership-version:'.$membership->access_version;

                $hasCurrentMembershipToken = $token instanceof PersonalAccessToken
                    && $versionAbility !== null
                    && in_array('platform-dashboard', $token->abilities, true)
                    && in_array($versionAbility, $token->abilities, true);
            }

            abort_unless(
                $membership !== null
                    && $hasCurrentMembershipToken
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
