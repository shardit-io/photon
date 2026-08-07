<?php

namespace Init\Auth\Database\Seeders\Role;

use Init\Auth\Helpers\AuthHelper;

class DefaultRoleSeederDataFactory implements RoleSeederDataFactory
{
  public static function getData(): array
  {
    return [
      'roles' => [
        [
          'role' => [
            'name' => 'admin',
            'guard_name' => 'web',
            'label' => 'Администратор',
          ],
          'permissions' => [AuthHelper::suPermission()],
        ],
        [
          'role' => [
            'name' => 'user',
            'guard_name' => 'web',
            'label' => 'Пользователь',
          ],
          'permissions' => [],
        ],
      ],
      
      'permissions' => [
        AuthHelper::suPermission(),
      ],
    ];
  }
}
