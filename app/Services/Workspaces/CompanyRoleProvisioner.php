<?php

namespace App\Services\Workspaces;

use App\Models\Company;
use App\Support\WorkspacePermissions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CompanyRoleProvisioner
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function provision(Company $company): void
    {
        foreach (WorkspacePermissions::COMPANY as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        $this->teamContext->runInCompany($company->id, function (): void {
            $manager = Role::findOrCreate('company_manager', 'web');
            $manager->syncPermissions(
                collect(WorkspacePermissions::COMPANY)
                    ->map(fn (string $name) => Permission::findByName($name, 'web')),
            );

            $staff = Role::findOrCreate('company_staff', 'web');
            $staff->syncPermissions(
                collect(WorkspacePermissions::COMPANY_STAFF_DEFAULT)
                    ->map(fn (string $name) => Permission::findByName($name, 'web')),
            );
        });
    }
}
