<?php

namespace Init\Auth\Filament\Cluster\Resources\Users\Pages;

use Filament\Resources\Pages\CreateRecord;

use Init\Auth\Filament\Cluster\Resources\Users\UserResource;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}
