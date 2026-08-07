<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Actions;

use Filament\Actions\Action;
use Init\Publication\Commands\DiscardPublicationDraft;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;

final class DiscardDraft
{
    public static function make(): Action
    {
        return Action::make('discardDraft')
            ->label('Discard Draft')
            ->color('gray')
            ->authorize(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()))
            ->visible(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()) && $livewire->getRecord()->draft_payload !== null)
            ->action(fn (EditPublication $livewire): mixed => $livewire->runPublicationAction(
                new DiscardPublicationDraft(
                    aggregateId: (string) $livewire->getRecord()->getKey(),
                    expectedAggregateVersion: $livewire->expectedAggregateVersionForRecord(),
                ),
                $livewire->expectedAggregateVersionForRecord() + 1,
                expectHiddenLiveProjection: $livewire->getRecord()->current_payload === null,
            ));
    }
}
