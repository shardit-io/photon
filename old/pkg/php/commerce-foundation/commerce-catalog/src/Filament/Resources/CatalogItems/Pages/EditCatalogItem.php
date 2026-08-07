<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Init\Commerce\Catalog\Commands\PublishProduct;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Support\ProductEventQuery;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\Releases\PreviewModeToggle;

class EditCatalogItem extends EditRecord
{
    use DispatchesEventSourcedMutations;

    protected static string $resource = CatalogItemResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $payload = $this->recordPayload($this->getRecord());

        return [
            ...$payload,
            'meta' => $payload['meta'] ?? [],
        ];
    }

    protected function afterFill(): void
    {
        $record = $this->getRecord();

        if ($record instanceof CatalogItem) {
            $this->primeExpectedAggregateVersion($record);
        }
    }

    protected function getHeaderActions(): array
    {
        if ($this->activeReleaseId() !== null) {
            return [];
        }

        return [
            Action::make('history')
                ->label('History')
                ->url(fn (): string => static::getResource()::getUrl('history', ['record' => $this->getRecord()])),
            Action::make('publish')
                ->label('Publish Draft')
                ->visible(fn (): bool => is_array($this->getRecord()->draft_payload ?? null))
                ->action(function (): void {
                    $record = $this->getRecord();
                    $expected = $this->expectedAggregateVersionForRecord();

                    DispatchCommand::run(new PublishProduct(
                        aggregateId: (string) $record->getKey(),
                        expectedAggregateVersion: $expected,
                    ));

                    $updated = $this->waitForProjection(
                        model: $record,
                        id: $record->getKey(),
                        minVersion: $expected + 1,
                    );

                    if ($updated instanceof CatalogItem) {
                        $this->record = $updated;
                        $this->reloadExpectedAggregateVersion($updated);
                        $this->form->fill($this->mutateFormDataBeforeFill([]));
                    }

                    Notification::make()
                        ->success()
                        ->title('Черновик опубликован')
                        ->send();
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['_photon_resolved_release_id'] = $this->activeReleaseId();

        return $data;
    }

    protected function eventSourcedFormStateMetadata(Model $record, array $data = []): array
    {
        if (! $record instanceof CatalogItem) {
            return [];
        }

        return app(ProductEventQuery::class)->editorState(
            $record,
            $this->activeReleaseId() === null ? 'draft' : 'release',
            $this->activeReleaseId(),
        );
    }

    protected function reloadExpectedAggregateVersion(Model $record, ?string $scope = null): int
    {
        if (! $record instanceof CatalogItem) {
            return parent::reloadExpectedAggregateVersion($record, $scope);
        }

        $state = $this->eventSourcedFormStateMetadata($record);

        return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
            $this,
            $record,
            (int) $state['expected_aggregate_version'],
            $scope,
            $state,
        );
    }

    protected function resolveRecord(int|string $key): Model
    {
        $toggle = app(PreviewModeToggle::class);
        $releaseId = $toggle->activeFromRequest();

        if ($releaseId !== null) {
            $previewRecord = CatalogItem::query()
                ->withReleasePlaceholders()
                ->find($key);

            if (
                $previewRecord instanceof CatalogItem
                && is_array($previewRecord->release_payload)
                && ($previewRecord->release_payload['release_id'] ?? null) === $releaseId
            ) {
                return $previewRecord;
            }
        }

        return CatalogItem::query()
            ->liveProjection()
            ->findOrFail($key);
    }

    private function primeExpectedAggregateVersion(CatalogItem $record): int
    {
        $state = $this->eventSourcedFormStateMetadata($record);

        return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
            $this,
            $record,
            (int) $state['expected_aggregate_version'],
            null,
            $state,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function recordPayload(CatalogItem $record): array
    {
        $releaseId = $this->activeReleaseId();

        if (
            $releaseId !== null
            && is_array($record->release_payload)
            && ($record->release_payload['release_id'] ?? null) === $releaseId
            && is_array($record->release_payload['payload'] ?? null)
        ) {
            return ProductPayload::normalize($record->release_payload['payload']);
        }

        if (is_array($record->draft_payload)) {
            return ProductPayload::normalize($record->draft_payload);
        }

        if (is_array($record->current_payload)) {
            return ProductPayload::normalize($record->current_payload);
        }

        return ProductPayload::fromProjection($record);
    }

    private function expectedAggregateVersionForRecord(): int
    {
        return $this->currentExpectedAggregateVersion()
            ?? (int) ($this->getRecord()->draft_aggregate_version ?? $this->getRecord()->current_aggregate_version ?? $this->getRecord()->version ?? 0);
    }

    private function activeReleaseId(): ?string
    {
        return app(PreviewModeToggle::class)->activeFromRequest();
    }
}
