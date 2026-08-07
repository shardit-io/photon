<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Cluster\Resources\Publications\Pages;

use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Filament\Cluster\Resources\Publications\Schemas\PublicationForm;
use Init\Publication\Filament\Resources\Publications\Pages\Concerns\HandlesPublicationTerms;

class CreatePublication extends CreateRecord
{
    use DispatchesEventSourcedMutations;
    use HandlesPublicationTerms;

    protected static string $resource = PublicationResource::class;

    public function form(Schema $schema): Schema
    {
        return PublicationForm::configure($schema, lockedEntityCode: static::getResource()::getScopedEntityCode());
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->extractPublicationTermIds($data);
    }

    protected function afterCreate(): void
    {
        $this->dispatchPublicationTermMembership($this->getRecord());
    }
}
