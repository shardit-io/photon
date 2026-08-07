<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Cluster\Resources\Publications\Pages\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Publication\Filament\Conflict\PublicationConflictPresenter;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;

trait InteractsWithPublicationRecordActions
{
    /**
     * @return array<string, mixed>
     */
    abstract protected function publicationEditorState(Publication $record): array;

    /**
     * @param  array<string, mixed>|null  $submittedActionData
     */
    public function runPublicationAction(
        Command $command,
        ?int $minVersion,
        ?array $submittedActionData = null,
        bool $expectHiddenLiveProjection = false,
    ): void
    {
        try {
            DispatchCommand::run($command);
        } catch (StaleDraftMergeRequiredException $exception) {
            if (is_array($submittedActionData) && $submittedActionData !== []) {
                $this->preservePublicationActionData($submittedActionData);
            }

            if (method_exists($this, 'onStaleDraft')) {
                $this->onStaleDraft(
                    $this->getRecord(),
                    is_array($this->data ?? null) ? $this->data : [],
                    $submittedActionData,
                    $exception->resolution,
                );
            }

            throw new Halt;
        } catch (ConcurrencyException $exception) {
            if (is_array($submittedActionData) && $submittedActionData !== []) {
                $this->preservePublicationActionData($submittedActionData);
            }

            $this->notifyPublicationConflict($exception, $submittedActionData ?? []);

            throw new Halt;
        } catch (AuthorizationException $exception) {
            Notification::make()
                ->danger()
                ->title('Команда публикации запрещена')
                ->body($exception->getMessage())
                ->send();

            throw new Halt;
        } catch (\LogicException $exception) {
            Notification::make()
                ->danger()
                ->title('Команда публикации отклонена')
                ->body($exception->getMessage())
                ->send();

            throw new Halt;
        }

        $record = $this->waitForProjection(
            model: $this->getRecord(),
            id: $this->getRecord()->getKey(),
            minVersion: $minVersion,
            expectDeleted: $expectHiddenLiveProjection,
        );

        if ($record instanceof Publication) {
            $this->record = $record;
            $this->afterPublicationActionCompleted($record);
            return;
        }

        if ($expectHiddenLiveProjection) {
            $placeholder = Publication::query()
                ->withReleasePlaceholders()
                ->find($this->getRecord()->getKey());

            if ($placeholder instanceof Publication) {
                $this->record = $placeholder;
                $this->afterPublicationActionCompleted($placeholder);
            }
        }
    }

    public function expectedAggregateVersionForRecord(): int
    {
        $expectedVersion = $this->currentExpectedAggregateVersion();

        if (is_int($expectedVersion)) {
            return $expectedVersion;
        }

        $record = $this->getRecord();

        if ($record instanceof Publication) {
            $state = $this->currentPublicationEditorState($record);

            return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
                $this,
                $record,
                (int) $state['expected_aggregate_version'],
                metadata: $state,
            );
        }

        foreach (['draft_aggregate_version', 'current_aggregate_version', 'version', 'aggregate_version'] as $column) {
            $value = $this->getRecord()->getAttribute($column);

            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return 0;
    }

    protected function notifyPublicationConflict(ConcurrencyException $exception, array $submittedActionData): void
    {
        $record = $this->getRecord();

        if (! $record instanceof Publication) {
            return;
        }

        PublicationConflictPresenter::for(
            $record,
            $submittedActionData,
            $exception,
            $this->currentEventSourcedFormStateMetadata()['baseline_event_id'] ?? null,
            (string) ($this->currentEventSourcedFormStateMetadata()['comparison_surface'] ?? 'published'),
            is_string($this->currentEventSourcedFormStateMetadata()['release_id'] ?? null)
                ? $this->currentEventSourcedFormStateMetadata()['release_id']
                : null,
        )->notify();
    }

    /**
     * @param  array<string, mixed>  $submittedActionData
     */
    protected function preservePublicationActionData(array $submittedActionData): void {}

    protected function afterPublicationActionCompleted(Publication $record): void
    {
        $this->reloadExpectedAggregateVersion($record);

        if (method_exists($this, 'fillForm')) {
            $this->fillForm();
        }

        if (method_exists($this, 'flushCachedTableRecords')) {
            $this->flushCachedTableRecords();
        }
    }

    private function publicationEventQuery(): PublicationEventQuery
    {
        return app(PublicationEventQuery::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function currentPublicationEditorState(Publication $record): array
    {
        $metadata = $this->currentEventSourcedFormStateMetadata();

        if (is_numeric($metadata['expected_aggregate_version'] ?? null)) {
            $metadata['expected_aggregate_version'] = max(0, (int) $metadata['expected_aggregate_version']);

            return $metadata;
        }

        return $this->publicationEditorState($record);
    }
}
