<?php

namespace Init\Auth\Filament\Cluster\Resources\Roles\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Auth\Filament\Cluster\Resources\Roles\RoleResource;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $record = static::getModel()::create($data);
        $record->syncPermissions($data['permissions'] ?? []);
        return $record;
    }
}
