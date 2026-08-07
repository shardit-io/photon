<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Init\Auth\Helpers\AuthHelper;
use Init\Auth\Models\User as BaseUser;

class User extends BaseUser implements FilamentUser
{
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() !== 'admin') {
            return true;
        }

        return $this->hasRole('admin') || $this->can(AuthHelper::suPermission());
    }
}
