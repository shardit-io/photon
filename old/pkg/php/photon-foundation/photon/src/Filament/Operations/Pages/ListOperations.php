<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Operations\Pages;

use Filament\Resources\Pages\ListRecords;
use Init\Photon\Filament\Operations\OperationResource;

final class ListOperations extends ListRecords
{
    protected static string $resource = OperationResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->resetErrorBag();
    }
}
