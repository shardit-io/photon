<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Cluster\Resources\Publications\Pages;

use Filament\Resources\Pages\EditRecord;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Filament\Support\Exceptions\Halt;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\Releases\PreviewModeToggle;
use Init\Photon\Filament\Releases\HandlesThreeWayMergeSubmission;
use Init\Photon\Filament\Releases\ThreeWayMergeUI;
use Init\Photon\Filament\TimeTravel\AsOfToggle;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\Releases\StaleDraftResolution;
use Init\Publication\Commands\ResolvePublicationDraftConflict;
use Init\Publication\Filament\Actions\Archive;
use Init\Publication\Filament\Actions\Correct;
use Init\Publication\Filament\Actions\DiscardDraft;
use Init\Publication\Filament\Actions\PublishDraft;
use Init\Publication\Filament\Actions\ResolveDraftConflict;
use Init\Publication\Filament\Actions\Restore;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\Concerns\InteractsWithPublicationRecordActions;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Filament\Cluster\Resources\Publications\Schemas\PublicationForm;
use Init\Publication\Filament\Resources\Publications\Pages\Concerns\HandlesPublicationTerms;
use Init\Publication\Models\Publication;

class EditPublication extends EditRecord implements HandlesThreeWayMergeSubmission
{
    use DispatchesEventSourcedMutations {
        handleRecordUpdate as private dispatchEventSourcedRecordUpdate;
    }
    use HandlesPublicationTerms;
    use InteractsWithPublicationRecordActions;

    protected static string $resource = PublicationResource::class;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $publicationEditorStateCache = null;

    private ?\DateTimeImmutable $photonResolvedAsOfTime = null;

    public ?string $photonResolvedReleaseId = null;

    public bool $photonResolvedReleaseKnown = false;

    private bool $photonResolvedAsOfKnown = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->resetErrorBag();
    }

    public function form(Schema $schema): Schema
    {
        return PublicationForm::configure(
            $schema,
            lockedEntityCode: static::getResource()::getScopedEntityCode(),
            mode: $this->getRecord(),
        );
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->mutatePublicationFormDataBeforeFill($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->activeAsOfTime() !== null) {
            throw new \LogicException('Historical publication mode is read-only.');
        }

        $data = $this->extractPublicationTermIds($data);
        $data['_photon_resolved_release_id'] = $this->activeReleaseId();

        return $data;
    }

    protected function afterFill(): void
    {
        $record = $this->getRecord();

        if ($record instanceof Publication) {
            $this->primeExpectedAggregateVersion($record);
        }
    }

    protected function afterSave(): void
    {
        $this->dispatchPublicationTermMembership($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        if ($this->activeAsOfTime() !== null || $this->activeReleaseId() !== null) {
            return [];
        }

        return [
            ResolveDraftConflict::make(),
            PublishDraft::make(),
            DiscardDraft::make(),
            Archive::make(),
            Restore::make(),
            Correct::make(),
        ];
    }

    protected function reloadExpectedAggregateVersion(Model $record, ?string $scope = null): int
    {
        if (! $record instanceof Publication) {
            return parent::reloadExpectedAggregateVersion($record, $scope);
        }

        $state = $this->refreshPublicationEditorState($record);

        return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
            $this,
            $record,
            (int) $state['expected_aggregate_version'],
            $scope,
            $state,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function eventSourcedFormStateMetadata(Model $record, array $data = []): array
    {
        return $record instanceof Publication
            ? $this->publicationEditorState($record)
            : [];
    }

    private function primeExpectedAggregateVersion(Publication $record, ?string $scope = null): int
    {
        $state = $this->publicationEditorState($record);

        return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
            $this,
            $record,
            (int) $state['expected_aggregate_version'],
            $scope,
            $state,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function publicationEditorState(Publication $record): array
    {
        if ($asOf = $this->activeAsOfTime()) {
            return $this->publicationEditorStateCache
                ??= $this->publicationEventQuery()->editorAsOf((string) $record->getKey(), $asOf)['editor_state'];
        }

        return $this->publicationEditorStateCache
            ??= $this->publicationEventQuery()->editorState(
                $record,
                surface: $this->activeReleaseId() === null ? 'draft' : 'release',
                releaseId: $this->activeReleaseId(),
            );
    }

    private function refreshPublicationEditorState(Publication $record): array
    {
        if ($asOf = $this->activeAsOfTime()) {
            return $this->publicationEditorStateCache = $this->publicationEventQuery()->editorAsOf(
                (string) $record->getKey(),
                $asOf,
            )['editor_state'];
        }

        return $this->publicationEditorStateCache = $this->publicationEventQuery()->editorState(
            $record,
            surface: $this->activeReleaseId() === null ? 'draft' : 'release',
            releaseId: $this->activeReleaseId(),
        );
    }

    protected function resolveRecord(int|string $key): Model
    {
        $resource = static::getResource();

        if ($asOf = app(AsOfToggle::class)->activeFromRequest()) {
            $historical = $this->publicationEventQuery()->editorAsOf((string) $key, $asOf);

            abort_if($historical['unavailable'], 404);
            abort_unless($resource::canEdit($historical['record']), 404);

            $this->rememberResolvedAsOfTime($asOf);
            $this->rememberResolvedReleaseId(null);

            return $historical['record'];
        }

        $toggle = app(PreviewModeToggle::class);
        $releaseId = $toggle->activeFromRequest();

        if ($releaseId !== null) {
            $previewRecord = Publication::query()
                ->withReleasePlaceholders()
                ->find($key);

            if (
                $previewRecord instanceof Publication
                && is_array($previewRecord->release_payload)
                && ($previewRecord->release_payload['release_id'] ?? null) === $releaseId
            ) {
                abort_unless($resource::canEdit($previewRecord), 404);
                $this->rememberResolvedReleaseId($releaseId, $toggle);

                return $previewRecord;
            }
        }

        $this->rememberResolvedAsOfTime(null);
        $this->rememberResolvedReleaseId(null, $toggle);

        $record = $resource::resolveRecordRouteBinding($key);

        if (! $record instanceof Model) {
            throw (new ModelNotFoundException)->setModel($this->getModel(), [$key]);
        }

        return $record;
    }

    protected function getFormActions(): array
    {
        if ($this->activeAsOfTime() !== null) {
            return [];
        }

        return parent::getFormActions();
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if ($this->activeAsOfTime() !== null) {
            throw new \LogicException('Historical publication mode is read-only.');
        }

        return $this->dispatchEventSourcedRecordUpdate($record, $data);
    }

    private function activeReleaseId(): ?string
    {
        $toggle = app(PreviewModeToggle::class);

        if ($this->photonResolvedReleaseKnown) {
            return $toggle->rememberResolvedRelease($this->photonResolvedReleaseId);
        }

        return $this->rememberResolvedReleaseId($toggle->activeFromRequest(), $toggle);
    }

    private function activeAsOfTime(): ?\DateTimeImmutable
    {
        $toggle = app(AsOfToggle::class);

        if ($this->photonResolvedAsOfKnown) {
            return $toggle->rememberResolvedTime($this->photonResolvedAsOfTime);
        }

        return $this->rememberResolvedAsOfTime($toggle->activeFromRequest(), $toggle);
    }

    private function rememberResolvedReleaseId(?string $releaseId, ?PreviewModeToggle $toggle = null): ?string
    {
        $toggle ??= app(PreviewModeToggle::class);
        $this->photonResolvedReleaseId = $releaseId;
        $this->photonResolvedReleaseKnown = true;

        return $toggle->rememberResolvedRelease($releaseId);
    }

    private function rememberResolvedAsOfTime(
        ?\DateTimeImmutable $timestamp,
        ?AsOfToggle $toggle = null,
    ): ?\DateTimeImmutable {
        $toggle ??= app(AsOfToggle::class);
        $this->photonResolvedAsOfTime = $timestamp;
        $this->photonResolvedAsOfKnown = true;

        return $toggle->rememberResolvedTime($timestamp);
    }

    /**
     * @param  array<string, mixed>  $submittedData
     */
    protected function onEventSourcedConflict(Model $record, array $submittedData, ConcurrencyException $exception): void
    {
        if ($record instanceof Publication) {
            $this->notifyPublicationConflict($exception, $submittedData);
        }

        if ($submittedData !== []) {
            $this->data = $submittedData;
            $this->form->fill($submittedData);
        }
    }

    protected function onStaleDraft(
        Model $record,
        array $submittedData,
        ?array $submittedActionData,
        StaleDraftResolution $resolution,
    ): void {
        if ($submittedData !== []) {
            $this->data = $submittedData;
            $this->form->fill($submittedData);
        }

        if (is_array($submittedActionData) && $submittedActionData !== []) {
            $this->preservePublicationActionData($submittedActionData);
        }

        if (! $record instanceof Publication) {
            return;
        }

        $this->publicationEditorStateCache = null;

        app(ThreeWayMergeUI::class)->open(
            component: $this,
            record: $record,
            resolution: $resolution,
            submittedData: $submittedData,
            submittedActionData: $submittedActionData,
        );
    }

    public function hasPendingDraftMerge(): bool
    {
        return $this->threeWayMergeState() !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function threeWayMergeState(): array
    {
        return app(ThreeWayMergeUI::class)->state($this);
    }

    /**
     * @param  array<string, string>  $fieldSelections
     * @param  array<string, mixed>  $state
     */
    public function submitThreeWayMerge(array $fieldSelections, array $state): void
    {
        $command = new ResolvePublicationDraftConflict(
            aggregateId: (string) $this->getRecord()->getKey(),
            fieldSelections: $fieldSelections,
            expectedAggregateVersion: is_numeric($state['expected_aggregate_version'] ?? null)
                ? max(0, (int) $state['expected_aggregate_version'])
                : $this->expectedAggregateVersionForRecord(),
        );

        try {
            DispatchCommand::run($command);
        } catch (ConcurrencyException $exception) {
            app(ThreeWayMergeUI::class)->close($this);
            $this->notifyPublicationConflict($exception, is_array($state['submitted_action_data'] ?? null) ? $state['submitted_action_data'] : []);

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

        $updated = $this->waitForProjection(
            model: $this->getRecord(),
            id: $this->getRecord()->getKey(),
            minVersion: ((int) ($this->getRecord()->draft_aggregate_version ?? $this->getRecord()->version ?? 0)) + 1,
        );

        if ($updated instanceof Publication) {
            $this->record = $updated;
            $this->reloadExpectedAggregateVersion($updated);
        }

        app(ThreeWayMergeUI::class)->close($this);

        $submittedData = is_array($state['submitted_data'] ?? null) ? $state['submitted_data'] : [];

        if ($submittedData !== []) {
            $this->data = $submittedData;
            $this->form->fill($submittedData);
        } elseif (method_exists($this, 'fillForm')) {
            $this->fillForm();
        }

        $submittedActionData = is_array($state['submitted_action_data'] ?? null) ? $state['submitted_action_data'] : [];

        if ($submittedActionData !== []) {
            $this->preservePublicationActionData($submittedActionData);
        }
    }

    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function submitDraftConflictAction(array $fieldSelections): void
    {
        $this->submitThreeWayMerge($fieldSelections, $this->threeWayMergeState());
    }

    /**
     * @param  array<string, mixed>  $submittedActionData
     */
    protected function preservePublicationActionData(array $submittedActionData): void
    {
        $mountedActionIndex = array_key_last($this->mountedActions ?? []);

        if (! is_int($mountedActionIndex)) {
            return;
        }

        if (
            ($this->mountedActions[$mountedActionIndex]['name'] ?? null) === 'resolveDraftConflict'
            && $mountedActionIndex > 0
        ) {
            $mountedActionIndex--;
        }

        $this->mountedActions[$mountedActionIndex]['data'] = $submittedActionData;
    }
}
