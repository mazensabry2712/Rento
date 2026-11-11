<?php

namespace App\Enums;

enum UserRole: string
{
    case Student = 'student';

    case Tenant = 'tenant';

    case Owner = 'owner';

    case Broker = 'broker';

    case Admin = 'admin';

    /**
     * @return list<string>
     */
    public static function publicRegistrationValues(): array
    {
        return [
            self::Student->value,
            self::Tenant->value,
            self::Owner->value,
            self::Broker->value,
        ];
    }
}
