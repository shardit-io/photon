<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\Filament\Releases\Schemas\ReleaseForm;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseView;

class EditRelease extends EditRecord
{
    use DispatchesEventSourcedMutations;

    protected static string $resource = ReleaseResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->resetErrorBag();
    }

    public function form(Schema $schema): Schema
    {
        return ReleaseForm::configure($schema);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publish')
                ->label('Publish')
                ->requiresConfirmation()
                ->authorize(fn (): bool => ReleaseResource::canEdit($this->getRecord()))
                ->visible(fn (ReleaseView $record): bool => in_array($record->status, [Release::STATUS_DRAFT, Release::STATUS_SCHEDULED], true))
                ->action(fn (): mixed => $this->runReleaseAction(new PublishRelease(
                    aggregateId: (string) $this->getRecord()->getKey(),
                    expectedAggregateVersion: (int) ($this->getRecord()->aggregate_version ?? 0),
                ))),
            Action::make('cancel')
                ->label('Cancel')
                ->requiresConfirmation()
                ->color('danger')
                ->authorize(fn (): bool => ReleaseResource::canEdit($this->getRecord()))
                ->visible(fn (ReleaseView $record): bool => in_array($record->status, [Release::STATUS_DRAFT, Release::STATUS_SCHEDULED], true))
                ->action(fn (): mixed => $this->runReleaseAction(new CancelRelease(
                    aggregateId: (string) $this->getRecord()->getKey(),
                    expectedAggregateVersion: (int) ($this->getRecord()->aggregate_version ?? 0),
                ))),
        ];
    }

    private function runReleaseAction(object $command): void
    {
        try {
            DispatchCommand::run($command);
        } catch (\Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Release action failed')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        $this->record = ReleaseView::query()
            ->with(['dependencies', 'contents'])
            ->findOrFail($this->getRecord()->getKey());

        $this->fillForm();
    }
}
