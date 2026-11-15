<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $team = config('permission.column_names.team_foreign_key', 'company_id');
        $role = config('permission.column_names.role_pivot_key', 'role_id');
        $permission = config('permission.column_names.permission_pivot_key', 'permission_id');
        $model = config('permission.column_names.model_morph_key', 'model_id');

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('roles', function (Blueprint $table) use ($team): void {
            $table->id();
            // Platform scope 0 is reserved; company workspaces use IDs >= 1.
            $table->unsignedBigInteger($team)->default(0);
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique([$team, 'name', 'guard_name']);
            $table->index($team, 'roles_company_scope_index');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) use ($team, $permission, $model): void {
            $table->unsignedBigInteger($team)->default(0);
            $table->unsignedBigInteger($permission);
            $table->string('model_type');
            $table->unsignedBigInteger($model);
            $table->index([$model, 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->foreign($permission)->references('id')->on('permissions')->cascadeOnDelete();
            $table->primary([$team, $permission, $model, 'model_type'], 'model_has_permissions_company_model_primary');
        });

        Schema::create('model_has_roles', function (Blueprint $table) use ($team, $role, $model): void {
            $table->unsignedBigInteger($team)->default(0);
            $table->unsignedBigInteger($role);
            $table->string('model_type');
            $table->unsignedBigInteger($model);
            $table->index([$model, 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->foreign($role)->references('id')->on('roles')->cascadeOnDelete();
            $table->primary([$team, $role, $model, 'model_type'], 'model_has_roles_company_model_primary');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) use ($role, $permission): void {
            $table->unsignedBigInteger($permission);
            $table->unsignedBigInteger($role);
            $table->foreign($permission)->references('id')->on('permissions')->cascadeOnDelete();
            $table->foreign($role)->references('id')->on('roles')->cascadeOnDelete();
            $table->primary([$permission, $role], 'role_has_permissions_permission_role_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
