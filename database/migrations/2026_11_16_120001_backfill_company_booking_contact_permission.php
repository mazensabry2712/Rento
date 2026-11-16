<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use Spatie\\Permission\\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'company.bookings.view_tenant_contact';

    private const BACKFILL_TABLE = 'company_manager_tenant_contact_permission_backfills';

    public function up(): void
    {
        // Track only assignments created by this migration so rollback never
        // removes a permission that was already granted manually.
        if (! Schema::hasTable(self::BACKFILL_TABLE)) {
            Schema::create(self::BACKFILL_TABLE, function (Blueprint $table): void {
                $table->unsignedBigInteger('role_id')->primary();
            });
        }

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
                $roleIds = $roles->pluck('id');

                $alreadyAssignedRoleIds = DB::table('role_has_permissions')
                    ->where('permission_id', $permissionId)
                    ->whereIn('role_id', $roleIds)
                    ->pluck('role_id');

                $roleIdsToBackfill = $roleIds->diff($alreadyAssignedRoleIds)->values();

                if ($roleIdsToBackfill->isEmpty()) {
                    return;
                }

                DB::table('role_has_permissions')->insertOrIgnore(
                    $roleIdsToBackfill
                        ->map(fn ($roleId): array => [
                            'permission_id' => $permissionId,
                            'role_id' => $roleId,
                        ])
                        ->all(),
                );

                DB::table(self::BACKFILL_TABLE)->insertOrIgnore(
                    $roleIdsToBackfill
                        ->map(fn ($roleId): array => ['role_id' => $roleId])
                        ->all(),
                );
            });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Older installations may already have run the previous implementation
        // of this migration. Without provenance, retaining grants is safer than
        // deleting manually assigned permissions from every company manager.
        if (! Schema::hasTable(self::BACKFILL_TABLE)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return;
        }

        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        $backfilledRoleIds = DB::table(self::BACKFILL_TABLE)->pluck('role_id');

        if ($permissionId !== null && $backfilledRoleIds->isNotEmpty()) {
            DB::table('role_has_permissions')
                ->where('permission_id', $permissionId)
                ->whereIn('role_id', $backfilledRoleIds)
                ->delete();
        }

        Schema::dropIfExists(self::BACKFILL_TABLE);

        // Keep the permission row: direct assignments or other roles may use it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
