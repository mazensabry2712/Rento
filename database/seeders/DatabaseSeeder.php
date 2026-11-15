<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(PermissionCatalogSeeder::class);

        User::factory()->create([
            'full_name' => 'Test User',
            'email' => 'test@example.com',
            'role' => UserRole::Tenant,
        ]);
    }
}
