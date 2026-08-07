<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Actions;

use Filament\Actions\Action;
use Init\Publication\Commands\RestorePublication;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;

final class Restore
{
    public static function make(): Action
    {
        return Action::make('restorePublication')
            ->label('Restore')
            ->color('success')
            ->authorize(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()))
            ->visible(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()) && $livewire->getRecord()->status->value === 'archived')
            ->action(fn (EditPublication $livewire): mixed => $livewire->runPublicationAction(
                new RestorePublication(
                    aggregateId: (string) $livewire->getRecord()->getKey(),
                    expectedAggregateVersion: $livewire->expectedAggregateVersionForRecord(),
                ),
                $livewire->expectedAggregateVersionForRecord() + 1,
            ));
    }
}
