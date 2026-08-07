<?php

namespace Init\Auth\Actions;

use Init\Auth\Data\AuthData;
use Init\Auth\Data\RoleData;
use Init\Auth\Features\Authorized\Actions\MeAction;
use Init\Auth\Models\User;

class MakeAuthDataAction
{
  public function execute(User $user): AuthData
  {
    $user->loadMissing(['roles', 'permissions']);
    $token = $user->createToken('auth_token');

    return AuthData::from([
      'token' => $token->plainTextToken,
      'user' => MeAction::payload($user),
      'roles' => $user->roles->map(fn($role) => RoleData::from([
        'name' => $role->name,
        'label' => $role->label,
      ])),
    ]);
  }
}
