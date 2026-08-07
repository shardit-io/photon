<?php

namespace Init\Commerce\Stock\Filament\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Filament\Tables\Columns\TextColumn;
use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Stock\Models\StockLevel;
use Init\Commerce\Stock\Models\Warehouse;
use Init\Photon\Filament\EventSourcedRelationManager;
use Init\Photon\VersionedState\Command;

class CatalogItemStockLevelsRelationManager extends EventSourcedRelationManager
{
    protected static string $relationship = 'stockLevels';

    protected static ?string $title = 'Остатки';

    protected function configureTable(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('warehouse.name')->label('Склад'),
                TextColumn::make('on_hand_quantity')->label('On hand'),
                TextColumn::make('allocated_quantity')->label('Reserved'),
                TextColumn::make('available_quantity')->label('Available'),
                TextColumn::make('updated_at')->label('Обновлено')->dateTime('d.m.Y H:i'),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Корректировать')
                    ->form([
                        TextInput::make('quantity_delta')
                            ->label('Изменение количества')
                            ->numeric()
                            ->required(),
                        TextInput::make('note')
                            ->label('Комментарий')
                            ->maxLength(255),
                    ]),
                DeleteAction::make()
                    ->hidden(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Корректировать остаток')
                    ->form([
                        Select::make('warehouse_id')
                            ->label('Склад')
                            ->options(fn (): array => $this->availableWarehouseOptions())
                            ->searchable()
                            ->required(),
                        TextInput::make('quantity_delta')
                            ->label('Изменение количества')
                            ->numeric()
                            ->required(),
                        TextInput::make('note')
                            ->label('Комментарий')
                            ->maxLength(255),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function commandForCreate(Model $ownerRecord, array $data): Command
    {
        return new AdjustProductInventory(
            aggregateId: (string) $ownerRecord->getKey(),
            warehouseId: (string) $data['warehouse_id'],
            quantityDelta: (int) $data['quantity_delta'],
            note: $this->nullableNote($data),
            expectedAggregateVersion: (int) ($data['expected_aggregate_version'] ?? $this->currentExpectedAggregateVersion() ?? 0),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function commandForUpdate(Model $ownerRecord, Model $record, array $data): Command
    {
        return new AdjustProductInventory(
            aggregateId: (string) $ownerRecord->getKey(),
            warehouseId: (string) $record->getAttribute('warehouse_id'),
            quantityDelta: (int) $data['quantity_delta'],
            note: $this->nullableNote($data),
            expectedAggregateVersion: (int) ($data['expected_aggregate_version'] ?? $this->currentExpectedAggregateVersion() ?? 0),
        );
    }

    protected function commandForDelete(Model $ownerRecord, Model $record): Command
    {
        throw new \LogicException('Stock levels are adjusted through product inventory events, not deleted.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRelationRecordCreation(array $data): Model
    {
        $ownerRecord = $this->getOwnerCatalogItem();
        $ownerVersion = (int) ($ownerRecord->version ?? 0);

        $data = $this->eventSourcedFormState()->mergeExpectedAggregateVersion(
            component: $this,
            record: $ownerRecord,
            data: $data,
            scope: $this->eventSourcedRelationScope(),
        );

        $this->dispatchRelationCommand($this->commandForCreate($ownerRecord, $data));
        $this->waitForProjection($ownerRecord, $ownerRecord->getKey(), $ownerVersion + 1);

        return StockLevel::query()
            ->where('catalog_item_id', $ownerRecord->getKey())
            ->where('warehouse_id', (string) $data['warehouse_id'])
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRelationRecordUpdate(Model $record, array $data): Model
    {
        $ownerRecord = $this->getOwnerCatalogItem();
        $ownerVersion = (int) ($ownerRecord->version ?? 0);

        $data = $this->eventSourcedFormState()->mergeExpectedAggregateVersion(
            component: $this,
            record: $ownerRecord,
            data: $data,
            scope: $this->eventSourcedRelationScope(),
        );

        $this->dispatchRelationCommand($this->commandForUpdate($ownerRecord, $record, $data));
        $this->waitForProjection($ownerRecord, $ownerRecord->getKey(), $ownerVersion + 1);

        return StockLevel::query()->findOrFail($record->getKey());
    }

    /**
     * @return array<string, string>
     */
    private function availableWarehouseOptions(): array
    {
        $ownerRecord = $this->getOwnerCatalogItem();
        $existingWarehouseIds = StockLevel::query()
            ->where('catalog_item_id', $ownerRecord->getKey())
            ->pluck('warehouse_id')
            ->all();

        return Warehouse::query()
            ->whereNotIn('id', $existingWarehouseIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function getOwnerCatalogItem(): CatalogItem
    {
        $ownerRecord = $this->getOwnerRecord();

        if (! $ownerRecord instanceof CatalogItem) {
            throw new \LogicException('CatalogItemStockLevelsRelationManager requires a catalog item owner record.');
        }

        return $ownerRecord;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nullableNote(array $data): ?string
    {
        $note = $data['note'] ?? null;

        if (! is_string($note)) {
            return null;
        }

        $note = trim($note);

        return $note === '' ? null : $note;
    }
}
