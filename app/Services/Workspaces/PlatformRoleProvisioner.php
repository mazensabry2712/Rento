<?php

namespace App\Services\Workspaces;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PlatformRoleProvisioner
{
    /**
     * @var array<string, array{label: string, description: string, permissions: list<string>}>
     */
    private const DEFINITIONS = [
        'company_viewer' => [
            'label' => 'مشاهد الشركات',
            'description' => 'عرض قائمة الشركات وبياناتها دون إنشاء أو إيقاف.',
            'permissions' => ['platform.companies.view'],
        ],
        'company_operator' => [
            'label' => 'مسؤول تشغيل الشركات',
            'description' => 'عرض الشركات وإنشاء مساحات عمل وإيقافها أو إعادة تفعيلها.',
            'permissions' => [
                'platform.companies.view',
                'platform.companies.create',
                'platform.companies.suspend',
            ],
        ],
        'platform_auditor' => [
            'label' => 'مراجع المنصة',
            'description' => 'عرض الشركات وسجل النشاط المركزي دون إجراء تغييرات.',
            'permissions' => [
                'platform.companies.view',
                'platform.audit.view',
            ],
        ],
    ];

    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    /**
     * @return array<string, array{label: string, description: string, permissions: list<string>}>
     */
    public function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public function provision(string $key): Role
    {
        $definition = self::DEFINITIONS[$key] ?? null;

        if ($definition === null) {
            throw new \InvalidArgumentException('Unknown platform staff role.');
        }

        return $this->teamContext->runInPlatform(function () use ($key, $definition): Role {
            $permissions = collect($definition['permissions'])
                ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

            $role = Role::findOrCreate('platform_'.$key, 'web');
            $role->syncPermissions($permissions);

            return $role;
        });
    }

    public function roleName(string $key): string
    {
        if (! array_key_exists($key, self::DEFINITIONS)) {
            throw new \InvalidArgumentException('Unknown platform staff role.');
        }

        return 'platform_'.$key;
    }
}
