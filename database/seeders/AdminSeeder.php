<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Local/dev logins. On a real server create admins with `php artisan hajri:admin` instead.
     */
    public function run(): void
    {
        Admin::updateOrCreate(
            ['email' => 'admin@hajribook.test'],
            ['name' => 'Administrator', 'password' => 'password', 'role' => Admin::ROLE_ADMIN, 'is_active' => true]
        );

        Admin::updateOrCreate(
            ['email' => 'support@hajribook.test'],
            ['name' => 'Support', 'password' => 'password', 'role' => Admin::ROLE_SUPPORT, 'is_active' => true]
        );
    }
}
