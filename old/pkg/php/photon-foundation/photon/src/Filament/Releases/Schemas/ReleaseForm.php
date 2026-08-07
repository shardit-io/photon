<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases\Schemas;

use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;
use Init\Photon\VersionedState\Releases\ReleaseView;

final class ReleaseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(255)
                    ->disabled(static fn (?ReleaseView $record): bool => static::isTerminal($record)),
                Select::make('depends_on_release_ids')
                    ->label('Dependencies')
                    ->multiple()
                    ->searchable()
                    ->getSearchResultsUsing(static function (?string $search): array {
                        return ReleaseView::query()
                            ->when(
                                is_string($search) && trim($search) !== '',
                                static fn ($query) => $query->where('name', 'like', '%'.trim($search).'%'),
                            )
                            ->orderBy('name')
                            ->limit(25)
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->getOptionLabelsUsing(static function (array $values): array {
                        if ($values === []) {
                            return [];
                        }

                        return ReleaseView::query()
                            ->whereIn('id', $values)
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->default([])
                    ->disabled(static fn (?ReleaseView $record): bool => static::isTerminal($record)),
            ]),
            Section::make('Contents')
                ->schema([
                    Placeholder::make('contents_panel')
                        ->label('Published contents')
                        ->content(static fn (?ReleaseView $record): string => static::contentsPanel($record)),
                    Placeholder::make('status_panel')
                        ->label('Status')
                        ->content(static fn (?ReleaseView $record): string => $record?->status ?? Release::STATUS_DRAFT),
                ]),
        ]);
    }

    private static function isTerminal(?ReleaseView $record): bool
    {
        return $record instanceof ReleaseView
            && in_array($record->status, [Release::STATUS_CANCELLED, Release::STATUS_PUBLISHED], true);
    }

    private static function contentsPanel(?ReleaseView $record): string
    {
        if (! $record instanceof ReleaseView) {
            return 'No release contents yet.';
        }

        if ($record->status === Release::STATUS_PUBLISHED) {
            $entries = array_map(
                static fn (array $entry): string => static::manifestLine(ReleasePublishManifestEntry::fromArray($entry)),
                is_array($record->published_manifest['entries'] ?? null) ? $record->published_manifest['entries'] : [],
            );

            return $entries === [] ? 'No published manifest entries.' : implode("\n", $entries);
        }

        $entries = $record->contents
            ->map(static function (ReleaseContentsProjection $content): string {
                $summary = is_array($content->summary) ? $content->summary : [];
                $label = $summary['title'] ?? $summary['name'] ?? $content->aggregate_id;

                return sprintf('%s:%s - %s', $content->aggregate_type, $content->aggregate_id, (string) $label);
            })
            ->all();

        return $entries === [] ? 'No staged contents yet.' : implode("\n", $entries);
    }

    private static function manifestLine(ReleasePublishManifestEntry $entry): string
    {
        $label = $entry->summary['title']
            ?? $entry->summary['name']
            ?? $entry->summary['slug']
            ?? $entry->aggregateId;

        return sprintf(
            '%s:%s - %s (release %d, live %d -> %d)',
            $entry->aggregateType,
            $entry->aggregateId,
            (string) $label,
            $entry->releaseVersion,
            $entry->liveVersionBefore,
            $entry->liveVersionAfter,
        );
    }
}
