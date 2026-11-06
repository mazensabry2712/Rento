<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    private const LOCAL_ADMIN_NAME = 'SMS Ark Admin';

    private const LOCAL_ADMIN_EMAIL = 'admin@sms-ark.test';

    private const LOCAL_ADMIN_PASSWORD = 'SmsArk@Admin2026!';

    public function run(): void
    {
        $useLocalCredentials = app()->environment(['local', 'testing']);

        $email = mb_strtolower(trim((string) (
            $useLocalCredentials
                ? self::LOCAL_ADMIN_EMAIL
                : config('sms_ark.admin.email')
        )));
        $password = (string) (
            $useLocalCredentials
                ? self::LOCAL_ADMIN_PASSWORD
                : config('sms_ark.admin.password')
        );
        $name = $useLocalCredentials
            ? self::LOCAL_ADMIN_NAME
            : trim((string) config('sms_ark.admin.name', self::LOCAL_ADMIN_NAME));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            throw new RuntimeException(
                'Set a valid SMS_ARK_ADMIN_EMAIL and SMS_ARK_ADMIN_PASSWORD before running AdminUserSeeder.',
            );
        }

        if (strlen($password) < 12) {
            throw new RuntimeException('The SMS Ark admin password must contain at least 12 characters.');
        }

        $admin = User::query()->where('email', $email)->first();

        if ($admin !== null && $admin->role !== UserRole::Admin) {
            throw new RuntimeException(
                'The configured admin email already belongs to a non-admin account. Use a dedicated admin email.',
            );
        }

        $admin ??= new User(['email' => $email]);

        $admin->forceFill([
            'full_name' => $name,
            'role' => UserRole::Admin,
            'status' => 'approved',
            'gender' => 'male',
            'phone' => '',
            'governorate' => null,
            'password' => $password,
        ])->save();
    }
}
