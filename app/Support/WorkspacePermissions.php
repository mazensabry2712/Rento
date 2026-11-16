<?php

namespace App\Support;

final class WorkspacePermissions
{
    public const PLATFORM = [
        'platform.companies.view',
        'platform.companies.create',
        'platform.companies.update',
        'platform.companies.suspend',
        'platform.permissions.manage',
        'platform.audit.view',
    ];

    public const COMPANY = [
        'company.workspace.view',
        'company.staff.view',
        'company.staff.create',
        'company.staff.permissions.delegate',
        'company.staff.suspend',
        'company.properties.view',
        'company.properties.create',
        'company.properties.update',
        'company.properties.delete',
        'company.properties.submit',
        'company.bookings.view',
        'company.bookings.view_tenant_contact',
        'company.bookings.respond',
        'company.settings.view',
        'company.settings.update',
        'company.audit.view',
    ];

    // New staff accounts start with no inherited permissions.
    // Every capability must be delegated explicitly by an authorized company user.
    public const COMPANY_STAFF_DEFAULT = [];

    /** @return list<string> */
    public static function all(): array
    {
        return [...self::PLATFORM, ...self::COMPANY];
    }
}
