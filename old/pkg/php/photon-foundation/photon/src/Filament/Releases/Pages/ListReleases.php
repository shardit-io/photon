<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Photon\Filament\Releases\ReleaseResource;

class ListReleases extends ListRecords
{
    protected static string $resource = ReleaseResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->resetErrorBag();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
