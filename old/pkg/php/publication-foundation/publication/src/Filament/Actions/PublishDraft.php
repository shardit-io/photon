<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Actions;

use Filament\Actions\Action;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;

final class PublishDraft
{
    public static function make(): Action
    {
        return Action::make('publishDraft')
            ->label('Publish Draft')
            ->authorize(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()))
            ->visible(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()) && $livewire->getRecord()->draft_payload !== null && $livewire->getRecord()->status->value !== 'archived')
            ->action(fn (EditPublication $livewire): mixed => $livewire->runPublicationAction(
                new PublishPublication(
                    aggregateId: (string) $livewire->getRecord()->getKey(),
                    expectedAggregateVersion: $livewire->expectedAggregateVersionForRecord(),
                ),
                $livewire->expectedAggregateVersionForRecord() + 1,
            ));
    }
}
