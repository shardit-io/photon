<?php

declare(strict_types=1);

namespace Init\Photon\Filament;

use Filament\Actions\BulkAction as FilamentBulkAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\Contracts\Editable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionDispatcher;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Init\Photon\Filament\InlineEdit\InlineEditCommand;
use Init\Photon\Filament\InlineEdit\InlineEditNotSupportedException;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\VersionedState\Command;
use Livewire\Attributes\Locked;
use RuntimeException;

abstract class EventSourcedRelationManager extends RelationManager
{
    /**
     * Shared Livewire state bag for expected aggregate versions.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $photonEventSourcedFormState = [];

    final public function table(Table $table): Table
    {
        $table = $this->configureTable($table);
        $this->configureInlineEditColumns($table);
        $this->configureBulkActions($table);

        if (! $table->hasAction('create')) {
            $table->pushHeaderActions([
                CreateAction::make(),
            ]);
        }

        if (! $table->hasAction('edit')) {
            $table->pushRecordActions([
                EditAction::make(),
            ]);
        }

        if (! $table->hasAction('delete')) {
            $table->pushRecordActions([
                DeleteAction::make(),
            ]);
        }

        if (($createAction = $table->getAction('create')) instanceof CreateAction) {
            $createAction->using(fn (array $data): Model => $this->handleRelationRecordCreation($data));
        }

        if (($editAction = $table->getAction('edit')) instanceof EditAction) {
            $editAction->using(fn (Model $record, array $data): Model => $this->handleRelationRecordUpdate($record, $data));
        }

        if (($deleteAction = $table->getAction('delete')) instanceof DeleteAction) {
            $deleteAction->using(function (Model $record): bool {
                $this->handleRelationRecordDeletion($record);

                return true;
            });
        }

        return $table;
    }

    abstract protected function configureTable(Table $table): Table;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function commandForCreate(Model $ownerRecord, array $data): Command;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function commandForUpdate(Model $ownerRecord, Model $record, array $data): Command;

    abstract protected function commandForDelete(Model $ownerRecord, Model $record): Command;

    /**
     * @return array<int, BulkActionDefinition>
     */
    public static function bulkActionDefinitions(): array
    {
        return [];
    }

    public static function sharedValidator(): ?SchemaValidator
    {
        return null;
    }

    /**
     * @return array<string, InlineEditCommand>
     */
    public static function inlineEditCommands(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRelationRecordCreation(array $data): Model
    {
        $ownerRecord = $this->getOwnerRecord();
        $existingKeys = $this->relatedRecordKeys();

        $data = $this->eventSourcedFormState()->mergeExpectedAggregateVersion(
            component: $this,
            record: $ownerRecord,
            data: $data,
            scope: $this->eventSourcedRelationScope(),
        );
        $data = $this->validateEventSourcedData($data, static::sharedValidator());

        $this->dispatchRelationCommand($this->commandForCreate($ownerRecord, $data));
        $lastRecordedEventId = DispatchCommand::lastRecordedEventId();
        $this->rememberRelationLastRecordedEventId($lastRecordedEventId);

        return $this->waitForCreatedRelationRecord($existingKeys, $lastRecordedEventId);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRelationRecordUpdate(Model $record, array $data): Model
    {
        $ownerRecord = $this->getOwnerRecord();
        $oldVersion = (int) ($record->version ?? 0);

        $data = $this->eventSourcedFormState()->mergeExpectedAggregateVersion(
            component: $this,
            record: $ownerRecord,
            data: $data,
            scope: $this->eventSourcedRelationScope(),
        );
        $data = $this->validateEventSourcedData($data, static::sharedValidator());

        $this->dispatchRelationCommand($this->commandForUpdate($ownerRecord, $record, $data));
        $lastRecordedEventId = DispatchCommand::lastRecordedEventId();
        $this->rememberRelationLastRecordedEventId($lastRecordedEventId);

        return $this->waitForProjection(
            model: $record,
            id: $record->getKey(),
            minVersion: $oldVersion + 1,
            lastRecordedEventId: $lastRecordedEventId,
        );
    }

    protected function handleRelationRecordDeletion(Model $record): void
    {
        $this->ensureExpectedAggregateVersionIsSeeded();
        $this->dispatchRelationCommand($this->commandForDelete($this->getOwnerRecord(), $record));
        $lastRecordedEventId = DispatchCommand::lastRecordedEventId();
        $this->rememberRelationLastRecordedEventId($lastRecordedEventId);

        $this->waitForProjection(
            model: $record,
            id: $record->getKey(),
            expectDeleted: true,
            lastRecordedEventId: $lastRecordedEventId,
        );
    }

    protected function dispatchRelationCommand(Command $command): mixed
    {
        return DispatchCommand::run($command);
    }

    protected function currentExpectedAggregateVersion(): ?int
    {
        $scope = $this->eventSourcedRelationScope();
        $state = $this->eventSourcedFormState();

        $expectedAggregateVersion = $state->expectedAggregateVersion($this, $scope);

        if (is_int($expectedAggregateVersion)) {
            return $expectedAggregateVersion;
        }

        $defaultScopeVersion = $state->expectedAggregateVersion($this);

        if (is_int($defaultScopeVersion)) {
            return $state->storeExpectedAggregateVersion($this, $this->getOwnerRecord(), $defaultScopeVersion, $scope);
        }

        return $state->captureExpectedAggregateVersion($this, $this->getOwnerRecord(), $scope);
    }

    protected function reloadExpectedAggregateVersion(): int
    {
        return $this->eventSourcedFormState()->reloadExpectedAggregateVersion(
            $this,
            $this->getOwnerRecord(),
            $this->eventSourcedRelationScope(),
        );
    }

    protected function eventSourcedRelationScope(): string
    {
        return $this->eventSourcedFormState()->scopeForRelationManager(
            $this->getOwnerRecord(),
            static::getRelationshipName(),
        );
    }

    protected function getProjectionRetryMaxAttempts(): int
    {
        return (int) config('photon-filament.projection_retry.max_attempts', 5);
    }

    protected function getProjectionRetryDelay(): int
    {
        return (int) config('photon-filament.projection_retry.delay_us', 200000);
    }

    /**
     * @param  Model|class-string<Model>  $model
     */
    protected function waitForProjection(
        Model|string $model,
        string|int $id,
        ?int $minVersion = null,
        bool $expectDeleted = false,
        ?string $lastRecordedEventId = null,
    ): ?Model {
        /** @var class-string<Model> $modelClass */
        $modelClass = is_string($model) ? $model : $model::class;

        return $this->guardRelationRead(
            surface: $this->relationRecordReadSurface($modelClass, $expectDeleted),
            subject: $this->relationRecordReadSubject($id, $expectDeleted),
            lastRecordedEventId: $lastRecordedEventId,
            read: fn (): ?Model => $this->readProjectionRecord($modelClass, $id, $minVersion, $expectDeleted),
        );
    }

    /**
     * @param  array<int, string>  $existingKeys
     */
    protected function waitForCreatedRelationRecord(array $existingKeys, ?string $lastRecordedEventId = null): Model
    {
        return $this->guardRelationRead(
            surface: $this->relationListReadSurface(),
            subject: $this->relationListReadSubject($existingKeys),
            lastRecordedEventId: $lastRecordedEventId,
            read: function () use ($existingKeys): Model {
                $record = $this->findNewRelatedRecord($existingKeys);

                if ($record instanceof Model) {
                    return $record;
                }

                throw new RuntimeException(sprintf(
                    'Unable to locate a newly created related record for [%s]. Override [%s::waitForCreatedRelationRecord()] if the relation cannot be diffed by key.',
                    static::class,
                    static::class,
                ));
            },
        );
    }

    protected function eventSourcedFormState(): EventSourcedFormState
    {
        /** @var EventSourcedFormState $state */
        $state = app(EventSourcedFormState::class);

        return $state;
    }

    /**
     * @return array<int, string>
     */
    private function relatedRecordKeys(): array
    {
        return $this->relationshipQuery()
            ->get()
            ->map(static fn (Model $record): string => (string) $record->getKey())
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $existingKeys
     */
    private function findNewRelatedRecord(array $existingKeys): ?Model
    {
        return $this->relationshipQuery()
            ->get()
            ->first(static fn (Model $record): bool => ! in_array((string) $record->getKey(), $existingKeys, true));
    }

    private function relationshipQuery(): Relation
    {
        /** @var Relation $relationship */
        $relationship = $this->getRelationship();

        return $relationship;
    }

    private function ensureExpectedAggregateVersionIsSeeded(): void
    {
        $this->currentExpectedAggregateVersion();
    }

    private function configureBulkActions(Table $table): void
    {
        $actions = array_map(
            fn (BulkActionDefinition $definition): FilamentBulkAction => $this->makeBulkAction($definition),
            static::bulkActionDefinitions(),
        );

        if ($actions !== []) {
            $table->pushBulkActions($actions);
        }
    }

    private function makeBulkAction(BulkActionDefinition $definition): FilamentBulkAction
    {
        $action = FilamentBulkAction::make($definition->name())
            ->action(fn (Collection $records, array $data = []) => $this->dispatchBulkAction($definition, $records, $data));

        if ($definition->hasConfirmationFields()) {
            $action->requiresConfirmation();
        }

        return $action;
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  array<string, mixed>  $data
     */
    protected function dispatchBulkAction(BulkActionDefinition $definition, Collection $records, array $data = []): mixed
    {
        return $this->bulkActionDispatcher()->run(
            $definition,
            $records,
            $data,
            static::sharedValidator(),
        );
    }

    private function configureInlineEditColumns(Table $table): void
    {
        foreach ($table->getColumns() as $column) {
            if (! $column instanceof Editable || ! $column instanceof Column) {
                continue;
            }

            $mapping = static::inlineEditCommands()[$column->getName()] ?? null;

            if ($mapping instanceof InlineEditCommand) {
                $column->updateStateUsing(fn (Model $record, mixed $state) => $this->handleInlineEditUpdate($mapping, $column, $record, $state));

                continue;
            }

            $column->updateStateUsing(function () use ($column): never {
                throw InlineEditNotSupportedException::forColumn(static::class, $column->getName());
            });
        }
    }

    private function handleInlineEditUpdate(
        InlineEditCommand $mapping,
        Column $column,
        Model $record,
        mixed $state,
    ): mixed {
        $validator = $mapping->sharedValidatorOr(static::sharedValidator());

        if ($validator instanceof SchemaValidator) {
            $state = $validator->validated($column->getName(), $state);
        }

        $oldVersion = (int) ($record->version ?? 0);
        $command = $mapping->makeCommand($record, $state, $this->currentExpectedAggregateVersion());

        $this->dispatchRelationCommand($command);
        $lastRecordedEventId = DispatchCommand::lastRecordedEventId();
        $this->rememberRelationLastRecordedEventId($lastRecordedEventId);

        $updated = $this->waitForProjection(
            model: $record,
            id: $record->getKey(),
            minVersion: $oldVersion + 1,
            lastRecordedEventId: $lastRecordedEventId,
        );

        return $updated?->getAttribute($column->getName());
    }

    private function bulkActionDispatcher(): BulkActionDispatcher
    {
        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        return $dispatcher;
    }

    private function readYourWritesGuard(): ReadYourWritesGuard
    {
        /** @var ReadYourWritesGuard $guard */
        $guard = app(ReadYourWritesGuard::class);

        return $guard;
    }

    private function rememberRelationLastRecordedEventId(?string $lastRecordedEventId): ?string
    {
        return $this->eventSourcedFormState()->storeLastRecordedEventId(
            $this,
            $this->getOwnerRecord(),
            $lastRecordedEventId,
            $this->eventSourcedRelationScope(),
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $read
     * @return T
     */
    protected function relationListReadSurface(): string
    {
        return static::class.':list';
    }

    /**
     * @param  array<int, string>  $existingKeys
     * @return array{owner_id:string, relationship:string, existing_keys:array<int, string>}
     */
    protected function relationListReadSubject(array $existingKeys): array
    {
        return [
            'owner_id' => (string) $this->getOwnerRecord()->getKey(),
            'relationship' => static::getRelationshipName(),
            'existing_keys' => array_values($existingKeys),
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function relationRecordReadSurface(string $modelClass, bool $expectDeleted = false): string
    {
        return static::class.':record';
    }

    /**
     * @return array{id:string, expect_deleted:bool}
     */
    protected function relationRecordReadSubject(string|int $id, bool $expectDeleted = false): array
    {
        return [
            'id' => (string) $id,
            'expect_deleted' => $expectDeleted,
        ];
    }

    private function guardRelationRead(string $surface, mixed $subject, ?string $lastRecordedEventId, callable $read): mixed
    {
        return $this->readYourWritesGuard()->read(
            surface: $surface,
            subject: $subject,
            lastRecordedEventId: $lastRecordedEventId,
            read: $read(...),
        );
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function readProjectionRecord(
        string $modelClass,
        string|int $id,
        ?int $minVersion,
        bool $expectDeleted,
    ): ?Model {
        $record = $modelClass::query()->find($id);

        if ($expectDeleted) {
            return $record;
        }

        if ($record instanceof Model) {
            $currentVersion = $this->aggregateVersionForRecord($record);

            if ($minVersion === null || $currentVersion >= $minVersion) {
                return $record;
            }
        }

        return $modelClass::query()->findOrFail($id);
    }

    private function aggregateVersionForRecord(Model $record): int
    {
        foreach (['draft_aggregate_version', 'current_aggregate_version', 'version', 'aggregate_version'] as $column) {
            $value = $record->getAttribute($column);

            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateEventSourcedData(array $data, ?SchemaValidator $sharedValidator): array
    {
        if ($sharedValidator === null) {
            return $data;
        }

        return $sharedValidator->validate($data);
    }
}
