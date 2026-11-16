<?php

namespace App\Services\Workspaces;

use App\Enums\UserRole;
use App\Models\PlatformMembership;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class PlatformWorkspaceMutationGuard
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    /**
     * Re-check the actor's current platform authorization inside a write
     * transaction so a concurrent suspension/revocation cannot be bypassed by
     * a request that passed route middleware just before the status changed.
     */
    public function ensurePermission(User $actor, string $permission): void
    {
        abort_unless(
            User::query()->whereKey($actor->id)->where('status', 'approved')->exists(),
            Response::HTTP_FORBIDDEN,
        );

        $this->teamContext->runInPlatform(function () use ($actor, $permission): void {
            $membership = PlatformMembership::query()
                ->where('user_id', $actor->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $isSuperAdmin = $membership !== null && $actor->hasRole('platform_super_admin');
            $hasCurrentMembershipToken = $isSuperAdmin;

            if ($actor->role === UserRole::Business) {
                $token = $actor->currentAccessToken();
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
                    && ($isSuperAdmin || $actor->can($permission)),
                Response::HTTP_FORBIDDEN,
            );
        }, $actor);
    }
}
