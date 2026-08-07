<?php

namespace Init\Auth\Database\Seeders;

use Illuminate\Database\Seeder;
use Init\Auth\Helpers\AuthHelper;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // You must use command for create admin user in production
        if (config('app.env') === 'production') {
            return;
        }

        $admin = AuthHelper::userClass()::updateOrCreate(
            ['email' => 'admin@init.kz'],
            [
                'name' => 'Admin',
                'password' => bcrypt('Admin123!'),
            ]
        );

        $admin->assignRole('admin');
    }
}
