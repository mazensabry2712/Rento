<?php

namespace App\Enums;

enum UserRole: string
{
    case Student = 'student';

    case Tenant = 'tenant';

    case Owner = 'owner';

    case Broker = 'broker';

    case Admin = 'admin';

    /** Company dashboard account, not a mobile-app role. */
    case Business = 'business';

    public function canManageProperties(): bool
    {
        return $this === self::Owner || $this === self::Broker;
    }

    /**
     * @return list<string>
     */
    public static function propertyManagerValues(): array
    {
        return [
            self::Owner->value,
            self::Broker->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function publicRegistrationValues(): array
    {
        return [
            self::Student->value,
            self::Tenant->value,
            ...self::propertyManagerValues(),
        ];
    }
}
