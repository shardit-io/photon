<?php

namespace Init\Auth\Actions;

use Illuminate\Support\Collection;
use Init\Auth\Models\Permission;
use Init\Auth\Models\Role;
use Init\Auth\Models\User;
use RuntimeException;

class SyncUserRoleAction
{
    public function execute(User $user, string $roleName): User
    {
        $normalizedRole = trim($roleName);

        if (! in_array($normalizedRole, ['partner', 'parent'], true)) {
            throw new RuntimeException('Unsupported role');
        }

        $currentRoles = $user->getRoleNames();

        if ($currentRoles->isNotEmpty() && ! $currentRoles->contains($normalizedRole)) {
            throw new RuntimeException($this->buildRoleConflictMessage($currentRoles));
        }

        $role = $this->resolveRole($normalizedRole);

        $user->syncRoles([$role]);

        return $user->loadMissing(['roles', 'permissions']);
    }

    private function resolveRole(string $roleName): Role
    {
        $guardName = 'web';
        $label = $roleName === 'partner' ? 'Партнер' : 'Родитель';

        /** @var Role $role */
        $role = Role::query()->firstOrCreate(
            [
                'name' => $roleName,
                'guard_name' => $guardName,
            ],
            [
                'label' => $label,
            ],
        );

        if ($role->label !== $label) {
            $role->forceFill(['label' => $label])->save();
        }

        if ($roleName === 'partner') {
            /** @var Permission $permission */
            $permission = Permission::query()->firstOrCreate(
                [
                    'name' => 'partner',
                    'guard_name' => $guardName,
                ],
                [
                    'label' => 'Партнер',
                    'description' => 'Доступ к партнерским сценариям',
                ],
            );

            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        return $role;
    }

    private function buildRoleConflictMessage(Collection $currentRoles): string
    {
        $currentRole = (string) $currentRoles->first();
        $currentRoleLabel = match ($currentRole) {
            'partner' => 'партнёра',
            'parent' => 'родителя',
            default => 'другого типа пользователя',
        };

        return "Этот аккаунт нельзя использовать для добавления компании. У него уже есть роль {$currentRoleLabel}, а этот сценарий доступен только партнёрам.";
    }
}
