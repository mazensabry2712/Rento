<?php

namespace App\Services\Workspaces;

use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

class PermissionTeamContext
{
    public const PLATFORM_TEAM_ID = 0;

    public function runInPlatform(callable $callback, ?User $user = null): mixed
    {
        return $this->runWithTeamId(self::PLATFORM_TEAM_ID, $callback, $user);
    }

    public function runInCompany(int $companyId, callable $callback, ?User $user = null): mixed
    {
        if ($companyId < 1) {
            throw new \InvalidArgumentException('A company workspace ID must be a positive integer.');
        }

        return $this->runWithTeamId($companyId, $callback, $user);
    }

    public function isPlatformSuperAdmin(User $user): bool
    {
        return $this->runInPlatform(
            fn (): bool => $user->platformMembership()->where('status', 'active')->exists()
                && $user->hasRole('platform_super_admin'),
            $user,
        );
    }

    private function runWithTeamId(int $teamId, callable $callback, ?User $user = null): mixed
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        $user?->unsetRelation('roles');
        $user?->unsetRelation('permissions');
        $registrar->setPermissionsTeamId($teamId);

        try {
            return $callback();
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $user?->unsetRelation('roles');
            $user?->unsetRelation('permissions');
        }
    }
}
