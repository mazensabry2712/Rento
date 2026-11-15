<?php

namespace Database\Seeders;

use App\Services\Workspaces\PermissionTeamContext;
use App\Support\WorkspacePermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (WorkspacePermissions::all() as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        app(PermissionTeamContext::class)->runInPlatform(function (): void {
            $superAdmin = Role::findOrCreate('platform_super_admin', 'web');
            $superAdmin->syncPermissions(
                collect(WorkspacePermissions::PLATFORM)
                    ->map(fn (string $name) => Permission::findByName($name, 'web')),
            );
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
