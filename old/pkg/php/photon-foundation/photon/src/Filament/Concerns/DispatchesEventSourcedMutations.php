<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Concerns;

use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Illuminate\Support\Facades\Context;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\Files\PendingStagedFileUpload;
use Init\Photon\VersionedState\Files\StagedFileMutationCoordinator;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Photon\VersionedState\Releases\StaleDraftResolution;
use Livewire\Attributes\Locked;

trait DispatchesEventSourcedMutations
{
    #[Locked]
    public array $photonEventSourcedFormState = [];

    public array $photonThreeWayMergeState = [];

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var class-string<EventSourcedResource> $resource */
        $resource = static::getResource();

        $newId = (string) Str::uuid7();
        $data = $this->validateEventSourcedData($data, $resource::sharedValidator());
        $command = $resource::commandForCreate($data, $newId);
        $workflowContext = DispatchCommand::makeContext();
        $pendingUploads = $this->stagedFileMutationCoordinator()->collect($data);

        try {
            DispatchCommand::run($command, $workflowContext);

            /** @var class-string<Model> $model */
            $model = $resource::getModel();
            $lastRecordedEventId = DispatchCommand::lastRecordedEventId();

            $record = $this->waitForProjection(
                model: $model,
                id: $newId,
                lastRecordedEventId: $lastRecordedEventId,
            );
            $this->rememberLastRecordedEventId($record, $lastRecordedEventId);

            $this->stagedFileMutationCoordinator()->finalize(
                resourceClass: $resource,
                workflowContext: $workflowContext,
                aggregateId: (string) $record->getKey(),
                aggregateVersion: $this->aggregateVersionForRecord($record, 1),
                uploads: $pendingUploads,
            );

            return $record;
        } catch (\Throwable $exception) {
            $this->recordEntityCreationFailure(
                resourceClass: $resource,
                aggregateId: $newId,
                workflowContext: $workflowContext,
                uploads: $pendingUploads,
            );

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var class-string<EventSourcedResource> $resource */
        $resource = static::getResource();

        $oldVersion = (int) ($record->version ?? 0);
        $data = $this->eventSourcedFormState()->mergeExpectedAggregateVersion(
            component: $this,
            record: $record,
            data: $data,
            scope: $this->eventSourcedFormStateScope($record, $data),
            metadata: $this->eventSourcedFormStateMetadata($record, $data),
        );
        $data = $this->validateEventSourcedData($data, $resource::sharedValidator());
        $command = $resource::commandForUpdate($record, $data);
        $workflowContext = DispatchCommand::makeContext();
        $pendingUploads = $this->stagedFileMutationCoordinator()->collect($data);

        try {
            DispatchCommand::run($command, $workflowContext);
        } catch (StaleDraftMergeRequiredException $exception) {
            $this->stagedFileMutationCoordinator()->cleanup(
                resourceClass: $resource,
                workflowContext: $workflowContext,
                aggregateId: (string) $record->getKey(),
                uploads: $pendingUploads,
            );

            $this->onStaleDraft(
                $record,
                $this->withoutStagedUploadReferences($data, $pendingUploads),
                null,
                $exception->resolution,
            );

            throw new Halt;
        } catch (ConcurrencyException $exception) {
            $this->stagedFileMutationCoordinator()->cleanup(
                resourceClass: $resource,
                workflowContext: $workflowContext,
                aggregateId: (string) $record->getKey(),
                uploads: $pendingUploads,
            );

            $this->onEventSourcedConflict(
                $record,
                $this->withoutStagedUploadReferences($data, $pendingUploads),
                $exception,
            );

            throw new Halt;
        } catch (\Throwable $e) {
            $this->stagedFileMutationCoordinator()->cleanup(
                resourceClass: $resource,
                workflowContext: $workflowContext,
                aggregateId: (string) $record->getKey(),
                uploads: $pendingUploads,
            );

            throw $e;
        }

        $scope = $this->eventSourcedFormStateScope($record, $data);
        $metadata = $this->eventSourcedFormStateMetadata($record, $data);
        $lastRecordedEventId = DispatchCommand::lastRecordedEventId();
        $updated = $this->waitForProjection(
            model: $record,
            id: $record->getKey(),
            minVersion: $oldVersion + 1,
            lastRecordedEventId: $lastRecordedEventId,
        );
        $this->rememberLastRecordedEventId($updated, $lastRecordedEventId, $scope, $metadata);

        $this->stagedFileMutationCoordinator()->finalize(
            resourceClass: $resource,
            workflowContext: $workflowContext,
            aggregateId: (string) $updated->getKey(),
            aggregateVersion: $this->aggregateVersionForRecord($updated, max(1, $oldVersion + 1)),
            uploads: $pendingUploads,
        );

        return $updated;
    }

    protected function deleteRecord(): void
    {
        $this->handleRecordDeletion($this->getRecord());

        $this->afterDelete();
    }

    protected function handleRecordDeletion(Model $record): void
    {
        /** @var class-string<EventSourcedResource> $resource */
        $resource = static::getResource();

        $command = $resource::commandForDelete($record);

        DispatchCommand::run($command);
        $lastRecordedEventId = DispatchCommand::lastRecordedEventId();

        $this->waitForProjection(
            model: $record,
            id: $record->getKey(),
            expectDeleted: true,
            lastRecordedEventId: $lastRecordedEventId,
        );
    }

    protected function waitForProjection(
        Model|string $model,
        string|int $id,
        ?int $minVersion = null,
        bool $expectDeleted = false,
        ?string $lastRecordedEventId = null,
    ): ?Model {
        /** @var class-string<Model> $modelClass */
        $modelClass = is_string($model) ? $model : get_class($model);

        return $this->readYourWritesGuard()->read(
            surface: $this->projectionReadSurface($modelClass),
            subject: $this->projectionReadSubject($id, $expectDeleted),
            lastRecordedEventId: $lastRecordedEventId,
            read: fn (): ?Model => $this->readProjectionRecord($modelClass, $id, $minVersion, $expectDeleted),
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
     * @param  array<string, mixed>  $data
     * @param  list<PendingStagedFileUpload>  $uploads
     * @return array<string, mixed>
     */
    protected function withoutStagedUploadReferences(array $data, array $uploads): array
    {
        foreach ($uploads as $upload) {
            $segments = explode('.', $upload->field);
            $cursor = &$data;
            $lastIndex = array_key_last($segments);

            foreach ($segments as $index => $segment) {
                if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                    unset($cursor);

                    continue 2;
                }

                if ($index === $lastIndex) {
                    unset($cursor[$segment]);
                    unset($cursor);

                    continue 2;
                }

                $cursor = &$cursor[$segment];
            }

            unset($cursor);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function eventSourcedFormStateScope(Model $record, array $data): ?string
    {
        return null;
    }

    protected function reloadExpectedAggregateVersion(Model $record, ?string $scope = null): int
    {
        return $this->eventSourcedFormState()->reloadExpectedAggregateVersion(
            $this,
            $record,
            $scope,
            $this->eventSourcedFormStateMetadata($record),
        );
    }

    protected function currentExpectedAggregateVersion(?string $scope = null): ?int
    {
        return $this->eventSourcedFormState()->expectedAggregateVersion($this, $scope);
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentEventSourcedFormStateMetadata(?string $scope = null): array
    {
        return $this->eventSourcedFormState()->metadata($this, $scope);
    }

    protected function currentLastRecordedEventId(?string $scope = null): ?string
    {
        return $this->eventSourcedFormState()->lastRecordedEventId($this, $scope);
    }

    protected function eventSourcedFormState(): EventSourcedFormState
    {
        /** @var EventSourcedFormState $state */
        $state = app(EventSourcedFormState::class);

        return $state;
    }

    protected function stagedFileMutationCoordinator(): StagedFileMutationCoordinator
    {
        /** @var StagedFileMutationCoordinator $coordinator */
        $coordinator = app(StagedFileMutationCoordinator::class);

        return $coordinator;
    }

    protected function readYourWritesGuard(): ReadYourWritesGuard
    {
        /** @var ReadYourWritesGuard $guard */
        $guard = app(ReadYourWritesGuard::class);

        return $guard;
    }

    protected function aggregateVersionForRecord(Model $record, int $fallback): int
    {
        foreach (['draft_aggregate_version', 'current_aggregate_version', 'version', 'aggregate_version'] as $column) {
            $value = $record->getAttribute($column);

            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return $fallback;
    }

    protected function onStaleDraft(
        Model $record,
        array $submittedData,
        ?array $submittedActionData,
        StaleDraftResolution $resolution,
    ): void {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function validateEventSourcedData(array $data, ?SchemaValidator $sharedValidator): array
    {
        if ($sharedValidator === null) {
            return $data;
        }

        return $sharedValidator->validate($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function eventSourcedFormStateMetadata(Model $record, array $data = []): array
    {
        return [];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function projectionReadSurface(string $modelClass): string
    {
        /** @var class-string<EventSourcedResource> $resource */
        $resource = static::getResource();

        return $resource::readYourWritesSurface();
    }

    /**
     * @return array{id:string, expect_deleted:bool}
     */
    protected function projectionReadSubject(string|int $id, bool $expectDeleted = false): array
    {
        return [
            'id' => (string) $id,
            'expect_deleted' => $expectDeleted,
        ];
    }

    protected function rememberLastRecordedEventId(
        Model $record,
        ?string $lastRecordedEventId,
        ?string $scope = null,
        array $metadata = [],
    ): ?string {
        return $this->eventSourcedFormState()->storeLastRecordedEventId(
            $this,
            $record,
            $lastRecordedEventId,
            $scope,
            $metadata,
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
        $record = Context::get('photon.ryW.record:' . $id) ?? $modelClass::query()->find($id);

        if ($expectDeleted) {
            return $record;
        }

        if ($record instanceof Model) {
            $currentVersion = $this->aggregateVersionForRecord($record, 0);

            if ($minVersion === null || $currentVersion >= $minVersion) {
                return $record;
            }
        }

        return $modelClass::query()->findOrFail($id);
    }

    /**
     * @param  class-string<EventSourcedResource>  $resourceClass
     * @param  list<PendingStagedFileUpload>  $uploads
     */
    private function recordEntityCreationFailure(
        string $resourceClass,
        string $aggregateId,
        \Init\Photon\VersionedState\Temporal\WorkflowContext $workflowContext,
        array $uploads,
    ): void {
        try {
            $this->eventStore()->append(
                EntityCreationFailed::fromPendingUploads(
                    creationAttemptId: $workflowContext->commandId,
                    aggregateType: $resourceClass::fileUploadAggregateType(),
                    aggregateId: $aggregateId,
                    uploads: $uploads,
                    metadata: new EventMetadata(
                        parentEventId: DispatchCommand::lastRecordedEventId(),
                        correlationId: $workflowContext->correlationId,
                        commandId: $workflowContext->commandId,
                        actor: $workflowContext->actor,
                    ),
                ),
                $resourceClass::fileUploadAggregateType(),
                $aggregateId,
                null,
            );
        } catch (\Throwable $recordingFailure) {
            if (function_exists('report')) {
                report($recordingFailure);
            }
        }
    }

    private function eventStore(): EventStore
    {
        /** @var EventStore $store */
        $store = app(EventStore::class);

        return $store;
    }

    /**
     * @param  array<string, mixed>  $submittedData
     */
    protected function onEventSourcedConflict(Model $record, array $submittedData, ConcurrencyException $exception): void {}
}
