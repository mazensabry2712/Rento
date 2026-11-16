<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'company.bookings.view_tenant_contact';

    public function up(): void
    {
        $teamColumn = config('permission.column_names.team_foreign_key', 'company_id');
        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId === null) {
            DB::table('permissions')->insertOrIgnore([
                'name' => self::PERMISSION,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permissionId = DB::table('permissions')
                ->where('name', self::PERMISSION)
                ->where('guard_name', 'web')
                ->value('id');
        }

        if ($permissionId === null) {
            throw new RuntimeException('Unable to provision the company tenant-contact permission.');
        }

        DB::table('roles')
            ->where('name', 'company_manager')
            ->where($teamColumn, '>', 0)
            ->orderBy('id')
            ->select('id')
            ->chunkById(500, function ($roles) use ($permissionId): void {
                $assignments = $roles->map(fn (object $role): array => [
                    'permission_id' => $permissionId,
                    'role_id' => $role->id,
                ])->all();

                if ($assignments !== []) {
                    DB::table('role_has_permissions')->insertOrIgnore($assignments);
                }
            });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        $teamColumn = config('permission.column_names.team_foreign_key', 'company_id');

        $companyManagerRoleIds = DB::table('roles')
            ->where('name', 'company_manager')
            ->where($teamColumn, '>', 0)
            ->pluck('id');

        if ($companyManagerRoleIds->isNotEmpty()) {
            DB::table('role_has_permissions')
                ->where('permission_id', $permissionId)
                ->whereIn('role_id', $companyManagerRoleIds)
                ->delete();
        }

        // Keep the permission row: direct assignments or other roles may use it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
