<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Illuminate\Support\Str;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;

final class ResolveDraftConflict
{
    public static function make(): Action
    {
        return Action::make('resolveDraftConflict')
            ->label('Resolve stale draft')
            ->authorize(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()) && $livewire->hasPendingDraftMerge())
            ->visible(fn (EditPublication $livewire): bool => PublicationResource::canEdit($livewire->getRecord()) && $livewire->hasPendingDraftMerge())
            ->modalHeading('Resolve stale draft')
            ->modalSubmitActionLabel('Apply merge')
            ->form(fn (EditPublication $livewire): array => self::form($livewire))
            ->action(function (EditPublication $livewire, array $data): void {
                $livewire->submitDraftConflictAction(self::flattenSelections((array) ($data['fieldSelections'] ?? [])));
            });
    }

    /**
     * @return array<int, Hidden|Placeholder|Select>
     */
    private static function form(EditPublication $livewire): array
    {
        $state = $livewire->threeWayMergeState();
        $draftChanged = array_values(array_filter((array) ($state['draft_changed_paths'] ?? []), 'is_string'));
        $releasedChanged = array_values(array_filter((array) ($state['released_changed_paths'] ?? []), 'is_string'));
        $allPaths = array_values(array_unique([...$draftChanged, ...$releasedChanged]));
        $components = [
            Placeholder::make('merge_summary')
                ->label('Summary')
                ->content('Compare the base, current, and draft values for each changed field, then choose which value should define the rebased draft.'),
        ];

        foreach ($allPaths as $path) {
            $fieldKey = 'fieldSelections.'.self::statePath($path);
            $sanitizedPath = str_replace(['.', ':'], '_', $path);
            $draftOnly = in_array($path, $draftChanged, true) && ! in_array($path, $releasedChanged, true);
            $currentOnly = in_array($path, $releasedChanged, true) && ! in_array($path, $draftChanged, true);

            $components[] = Placeholder::make('merge_field_'.$sanitizedPath)
                ->label($path)
                ->content(fn () => self::fieldSummary($livewire->threeWayMergeState(), $path));

            if ($draftOnly || $currentOnly) {
                $components[] = Hidden::make($fieldKey)
                    ->default($draftOnly ? 'draft' : 'current')
                    ->dehydrated();

                continue;
            }

            $components[] = Select::make($fieldKey)
                ->label('Resolution')
                ->options([
                    'draft' => 'Use draft value',
                    'current' => 'Use current value',
                ])
                ->required();
        }

        return $components;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function fieldSummary(array $state, string $path): string
    {
        $base = self::stringify(self::getByPath((array) ($state['base'] ?? []), $path));
        $current = self::stringify(self::getByPath((array) ($state['current'] ?? []), $path));
        $draft = self::stringify(self::getByPath((array) ($state['draft'] ?? []), $path));

        return sprintf("Base: %s\nCurrent: %s\nDraft: %s", $base, $current, $draft);
    }

    /**
     * @param  array<string, mixed>  $selections
     * @return array<string, string>
     */
    private static function flattenSelections(array $selections, string $prefix = ''): array
    {
        $flat = [];

        foreach ($selections as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat = [...$flat, ...self::flattenSelections($value, $path)];

                continue;
            }

            if (is_string($value) && $value !== '') {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function getByPath(array $payload, string $path): mixed
    {
        $segments = explode('.', $path);
        $cursor = $payload;

        foreach ($segments as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return null;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function statePath(string $path): string
    {
        return Str::of($path)->replace(':', '_')->toString();
    }
}
