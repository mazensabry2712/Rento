<?php

namespace App\Services\Workspaces;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class CompanyWorkspaceMutationGuard
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    /**
     * Lock the workspace before any membership/resource row is locked.
     *
     * Call this from inside the same DB transaction as the mutation. Company
     * suspension uses the same company-first lock order, so a write cannot
     * commit after a suspension has already committed using a stale request
     * that passed middleware earlier.
     */
    public function lockActiveWorkspace(Company $company, User $actor): void
    {
        abort_unless(
            User::query()->whereKey($actor->id)->where('status', 'approved')->exists(),
            Response::HTTP_FORBIDDEN,
        );

        $lockedCompany = Company::query()
            ->whereKey($company->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($this->teamContext->isPlatformSuperAdmin($actor)) {
            return;
        }

        abort_unless($actor->role === UserRole::Business, Response::HTTP_FORBIDDEN);
        abort_unless($lockedCompany->status === 'active', Response::HTTP_FORBIDDEN);

        $membership = CompanyMembership::query()
            ->where('company_id', $lockedCompany->id)
            ->where('user_id', $actor->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        $token = $actor->currentAccessToken();
        $membershipAbility = $membership instanceof CompanyMembership
            ? 'company-membership-version:'.$membership->id.':'.$membership->access_version
            : null;

        abort_unless(
            $membership instanceof CompanyMembership
                && $token instanceof PersonalAccessToken
                && in_array('company-dashboard', $token->abilities, true)
                && $membershipAbility !== null
                && in_array($membershipAbility, $token->abilities, true),
            Response::HTTP_FORBIDDEN,
        );
    }
}
