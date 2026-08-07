<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Actions;

use Filament\Actions\Action;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;

final class Archive
{
    public static function make(): Action
    {
        return Action::make('archivePublication')
            ->label('Archive')
            ->color('warning')
            ->authorize(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()))
            ->visible(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()) && $livewire->getRecord()->status->value !== 'archived' && $livewire->getRecord()->current_payload !== null && $livewire->getRecord()->draft_payload === null)
            ->action(fn (EditPublication $livewire): mixed => $livewire->runPublicationAction(
                new ArchivePublication(
                    aggregateId: (string) $livewire->getRecord()->getKey(),
                    expectedAggregateVersion: $livewire->expectedAggregateVersionForRecord(),
                ),
                $livewire->expectedAggregateVersionForRecord() + 1,
            ));
    }
}
