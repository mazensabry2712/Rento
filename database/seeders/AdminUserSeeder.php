<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) config('sms_ark.admin.email'));
        $password = (string) config('sms_ark.admin.password');
        $name = trim((string) config('sms_ark.admin.name', 'SMS Ark Admin'));

        if ($email === '' || $password === '') {
            throw new RuntimeException(
                'Set SMS_ARK_ADMIN_EMAIL and SMS_ARK_ADMIN_PASSWORD before running AdminUserSeeder.',
            );
        }

        if (strlen($password) < 12) {
            throw new RuntimeException('The SMS Ark admin password must contain at least 12 characters.');
        }

        User::query()->updateOrCreate(
            ['email' => mb_strtolower($email)],
            [
                'full_name' => $name,
                'role' => UserRole::Admin,
                'gender' => 'male',
                'phone' => '',
                'governorate' => null,
                'password' => $password,
            ],
        );
    }
}
