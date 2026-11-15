<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\PlatformMembership;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

class GrantSuperAdmin extends Command
{
    protected $signature = 'rento:grant-super-admin {email : Email of an existing approved RENTO admin account}';

    protected $description = 'Explicitly grant central RENTO Super Admin access to one approved admin account.';

    public function handle(PermissionTeamContext $teamContext): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            $this->error('No user was found for that email.');

            return self::FAILURE;
        }

        if ($user->role !== UserRole::Admin || $user->status !== 'approved') {
            $this->error('Only an existing approved RENTO admin account can receive Super Admin access.');

            return self::FAILURE;
        }

        $role = $teamContext->runInPlatform(
            fn () => Role::query()
                ->where('name', 'platform_super_admin')
                ->where('guard_name', 'web')
                ->first(),
            $user,
        );

        if (! $role instanceof Role) {
            $this->error('Permission catalog is missing. Run php artisan db:seed --class=PermissionCatalogSeeder first.');

            return self::FAILURE;
        }

        PlatformMembership::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'status' => 'active',
                'granted_by_user_id' => null,
                'revoked_by_user_id' => null,
                'granted_at' => now(),
                'revoked_at' => null,
            ],
        );

        $teamContext->runInPlatform(
            fn () => $user->syncRoles([$role]),
            $user,
        );

        $this->info("Super Admin access granted to {$email}. No other administrator account was changed.");

        return self::SUCCESS;
    }
}
