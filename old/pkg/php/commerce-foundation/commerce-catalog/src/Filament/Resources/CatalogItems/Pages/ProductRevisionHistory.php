<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Init\Commerce\Catalog\Commands\CorrectProductEvent;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Support\ProductEventQuery;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;

final class ProductRevisionHistory extends Page implements HasTable
{
    use Tables\Concerns\InteractsWithTable;

    protected static string $resource = CatalogItemResource::class;

    protected static ?string $title = 'Catalog item history';

    /**
     * @var array<string, mixed>
     */
    public array $photonEventSourcedFormState = [];

    public CatalogItem $record;

    public function mount(int|string $record): void
    {
        $this->record = CatalogItem::query()
            ->liveProjection()
            ->findOrFail($record);

        $state = app(ProductEventQuery::class)->editorState($this->record);

        app(EventSourcedFormState::class)->storeExpectedAggregateVersion(
            $this,
            $this->record,
            (int) $state['expected_aggregate_version'],
            null,
            $state,
        );
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => collect(app(ProductEventQuery::class)->historyRows((string) $this->record->getKey()))
                ->mapWithKeys(fn (array $row): array => [$row['key'] => $row])
                ->all())
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('label')->label('Event'),
                Tables\Columns\TextColumn::make('aggregate_version')->label('Version')->badge(),
                Tables\Columns\TextColumn::make('recorded_at')->label('Recorded')->since(),
                Tables\Columns\TextColumn::make('actor')->label('Actor')->placeholder('—'),
                Tables\Columns\TextColumn::make('corrects_event_id')->label('Correction')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('correct')
                    ->label('Correct')
                    ->visible(fn (array $record): bool => (bool) ($record['is_correctable'] ?? false))
                    ->schema([
                        Textarea::make('payload_json')
                            ->label('Replacement payload JSON')
                            ->rows(18)
                            ->required()
                            ->default(fn (array $record): string => (string) ($record['payload_json'] ?? '{}')),
                        Textarea::make('reason')
                            ->label('Reason')
                            ->rows(3)
                            ->required(),
                    ])
                    ->action(function (array $record, array $data): void {
                        $decoded = json_decode((string) ($data['payload_json'] ?? '{}'), true);

                        if (! is_array($decoded)) {
                            throw new \InvalidArgumentException('Replacement payload JSON must decode to an object.');
                        }

                        DispatchCommand::run(new CorrectProductEvent(
                            aggregateId: (string) $this->record->getKey(),
                            correctedEventId: (string) $record['event_id'],
                            replacementPayload: $decoded,
                            reason: (string) ($data['reason'] ?? ''),
                            expectedAggregateVersion: $this->expectedAggregateVersion(),
                        ));

                        $this->reloadExpectedAggregateVersion();
                        $this->record = CatalogItem::query()->liveProjection()->findOrFail($this->record->getKey());

                        Notification::make()
                            ->success()
                            ->title('Исправление сохранено')
                            ->send();
                    }),
            ]);
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../../../resources/views/filament/catalog-items/revision-history.blade.php', [
            'livewire' => $this,
            'record' => $this->record,
        ])->layout($this->getLayout(), [
            'livewire' => $this,
            'maxContentWidth' => $this->getMaxContentWidth(),
            ...$this->getLayoutData(),
        ]);
    }

    private function expectedAggregateVersion(): int
    {
        return app(EventSourcedFormState::class)->expectedAggregateVersion($this) ?? 0;
    }

    private function reloadExpectedAggregateVersion(): void
    {
        $record = CatalogItem::query()
            ->liveProjection()
            ->findOrFail($this->record->getKey());
        $state = app(ProductEventQuery::class)->editorState($record);

        app(EventSourcedFormState::class)->reloadExpectedAggregateVersion(
            $this,
            $record,
            null,
            $state,
        );
    }
}
