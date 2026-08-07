<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases\Pages;

use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\Filament\Releases\Schemas\ReleaseForm;

class CreateRelease extends CreateRecord
{
    use DispatchesEventSourcedMutations;

    protected static string $resource = ReleaseResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->resetErrorBag();
    }

    public function form(Schema $schema): Schema
    {
        return ReleaseForm::configure($schema);
    }
}
