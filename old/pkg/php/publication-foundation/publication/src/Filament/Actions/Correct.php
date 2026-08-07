<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Facades\Validator;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Filament\Cluster\Resources\Publications\Schemas\PublicationForm;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationPayload;

final class Correct
{
    public static function make(): Action
    {
        return Action::make('correctPublication')
            ->label('Correct')
            ->authorize(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()))
            ->visible(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()))
            ->form([
                Select::make('corrected_event_id')
                    ->label('Event')
                    ->options(fn (EditPublication $livewire): array => self::eventOptions((string) $livewire->getRecord()->getKey()))
                    ->searchable()
                    ->getSearchResultsUsing(fn (EditPublication $livewire, string $search): array => self::eventOptions((string) $livewire->getRecord()->getKey(), $search))
                    ->getOptionLabelUsing(fn (EditPublication $livewire, mixed $value): ?string => is_string($value) ? self::eventLabel((string) $livewire->getRecord()->getKey(), $value) : null)
                    ->required(),
                ...PublicationForm::correctionFields(),
                Textarea::make('reason')
                    ->label('Reason')
                    ->required()
                    ->rows(3),
            ])
            ->action(function (EditPublication $livewire, array $data): mixed {
                $replacementPayload = [];

                if (filled($data['slug'] ?? null)) {
                    $replacementPayload['slug'] = (string) $data['slug'];
                }

                Validator::make(
                    ['published_at' => $data['published_at'] ?? null],
                    ['published_at' => ['nullable', 'date']],
                )->validate();

                $rawPayload = PublicationForm::correctionPayloadFromData($data);

                if ($rawPayload !== []) {
                    $replacementPayload['payload'] = PublicationPayload::normalize($rawPayload);
                }

                return $livewire->runPublicationAction(
                    new CorrectPublicationEvent(
                        aggregateId: (string) $livewire->getRecord()->getKey(),
                        correctedEventId: (string) $data['corrected_event_id'],
                        replacementPayload: $replacementPayload,
                        reason: (string) $data['reason'],
                        expectedAggregateVersion: $livewire->expectedAggregateVersionForRecord(),
                    ),
                    null,
                    $data,
                );
            });
    }

    /**
     * @return array<string, string>
     */
    private static function eventOptions(string $aggregateId, ?string $search = null): array
    {
        $rows = collect(app(PublicationEventQuery::class)
            ->correctableEvents($aggregateId, $search))
            ->take(50)
            ->reverse()
            ->mapWithKeys(static function (object $row): array {
                return [(string) $row->event_id => self::labelForRow($row)];
            })
            ->all();

        return $rows;
    }

    private static function eventLabel(string $aggregateId, string $eventId): ?string
    {
        $row = app(PublicationEventQuery::class)->correctionTarget($aggregateId, $eventId);

        if ($row === null) {
            return null;
        }

        return self::labelForRow($row);
    }

    private static function labelForRow(object $row): string
    {
        $label = match ($row->event_type) {
            PublicationCreated::class => 'Created',
            PublicationDraftSaved::class => 'Draft Saved',
            PublicationPublished::class => 'Published',
            default => class_basename((string) $row->event_type),
        };

        return sprintf('%s (v%s)', $label, (string) $row->aggregate_version);
    }
}
