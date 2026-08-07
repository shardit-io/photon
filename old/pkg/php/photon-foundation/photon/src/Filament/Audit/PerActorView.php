<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Init\Photon\VersionedState\Audit\AuditActorFilter;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Livewire\Attributes\Url;
use UnitEnum;

final class PerActorView extends Page implements HasTable
{
    use Tables\Concerns\InteractsWithTable;

    protected static ?string $slug = 'audits/actors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    protected static ?string $title = 'Actor activity';

    protected ?string $subheading = 'Immutable Photon events filtered to one actor intent.';

    #[Url(as: 'actor_mode')]
    public ?string $actorMode = null;

    #[Url(as: 'actor_value')]
    public ?string $actorValue = null;

    #[Url(as: 'actor_type')]
    public ?string $actorType = null;

    #[Url(as: 'actor_id')]
    public ?string $actorId = null;

    #[Url(as: 'actor_label')]
    public ?string $actorLabel = null;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return app(AuditFilamentAccess::class)->canManageAnyAuditLog();
    }

    public static function url(
        ?string $actor_mode = null,
        ?string $actor_value = null,
        ?string $actor_type = null,
        ?string $actor_id = null,
        ?string $actor_label = null,
    ): string {
        try {
            return static::getUrl([
                'actor_mode' => $actor_mode,
                'actor_value' => $actor_value,
                'actor_type' => $actor_type,
                'actor_id' => $actor_id,
                'actor_label' => $actor_label,
            ]);
        } catch (RouteNotFoundException) {
            return '#';
        }
    }

    public function getTitle(): string
    {
        if ($this->resolvedActorFilter()?->isSystem()) {
            return 'System activity';
        }

        return sprintf('Actor activity · %s', $this->actorLabel ?? $this->actorId ?? $this->actorValue ?? 'unknown actor');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedTable::make(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->resolvedActorFilter() instanceof AuditActorFilter
                ? app(AuditQuery::class)->search(new AuditCriteria(actor: $this->resolvedActorFilter()))
                    ->get()
                    ->mapWithKeys(fn (AuditEntry $entry): array => [(string) $entry->event_id => $entry])
                    ->all()
                : [])
            ->paginated(false)
            ->defaultSort('append_order', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('event_type')
                    ->label('Event')
                    ->description(static fn (AuditEntry $record): string => sprintf(
                        '%s · %s · v%s',
                        $record->aggregate_type,
                        $record->aggregate_id,
                        (string) $record->aggregate_version,
                    ))
                    ->wrap(),
                Tables\Columns\TextColumn::make('correlation_id')
                    ->label('Correlation')
                    ->wrap(),
                Tables\Columns\TextColumn::make('recorded_at')
                    ->label('Recorded')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('inspectChain')
                    ->label('Inspect chain')
                    ->icon(Heroicon::OutlinedShare)
                    ->slideOver()
                    ->modalHeading(fn (AuditEntry $record): string => sprintf('Chain inspection · %s', $record->event_type))
                    ->modalSubmitAction(false)
                    ->modalContent(fn (AuditEntry $record) => CausationChainView::make(
                        app(AuditQuery::class)->inspect($record),
                    )->render()),
                Action::make('traceCorrelation')
                    ->label('Trace correlation')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (AuditEntry $record): bool => is_string($record->correlation_id) && $record->correlation_id !== '')
                    ->url(fn (AuditEntry $record): string => PerCorrelationTreeView::url(
                        correlation_id: (string) $record->correlation_id,
                        event_id: (string) $record->event_id,
                    )),
            ]);
    }

    private function resolvedActorFilter(): ?AuditActorFilter
    {
        if ($this->actorMode === 'system') {
            return AuditActorFilter::system();
        }

        if (
            $this->actorValue === null
            && $this->actorType === null
            && $this->actorId === null
            && $this->actorLabel === null
        ) {
            return null;
        }

        return AuditActorFilter::match(
            value: $this->actorValue,
            type: $this->actorType,
            id: $this->actorId,
            label: $this->actorLabel,
        );
    }
}
