<?php

namespace Init\Auth\Database\Seeders\Role;

use Illuminate\Database\Seeder;
use Init\Auth\Helpers\AuthHelper;
use Init\Core\Support\Assert;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        /** @var class-string<RoleSeederDataFactory> $class */
        $class = Assert::ensureIsA(
            config('init-auth.seeders.role_data_factory'),
            RoleSeederDataFactory::class
        );
        $data = $class::getData();

        $allPermissions = array_merge($data['permissions'] ?? [], [AuthHelper::suPermission()]);
        foreach ($data['roles'] as $roleData) {
            $allPermissions = array_merge($allPermissions, $roleData['permissions']);
        }
        $allPermissions = array_unique($allPermissions);

        $Permission = AuthHelper::permissionClass();
        $Role = AuthHelper::roleClass();

        foreach ($allPermissions as $permissionName) {
            $Permission::firstOrCreate(
                ['name' => $permissionName, 'guard_name' => 'web']
            );
        }

        foreach ($data['roles'] as $roleData) {
            $role = $Role::firstOrCreate(
                ['name' => $roleData['role']['name'], 'guard_name' => $roleData['role']['guard_name']],
                $roleData['role'],
            );

            if (!empty($roleData['permissions'])) {
                $permissions = $Permission::whereIn('name', $roleData['permissions'])
                    ->where('guard_name', 'web')
                    ->get();
                $role->syncPermissions($permissions);
            } else {
                $role->syncPermissions([]);
            }
        }
    }
}
