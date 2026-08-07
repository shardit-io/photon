<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Filament\Cluster\Resources\Parties\Schemas\PartyAddressForm;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyAddress;

class ManagePartyAddress extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = PartyResource::class;

    protected string $view = 'parties::filament.resources.parties.pages.manage-party-subject';

    public Party $party;

    public PartyAddress $address;

    public ?array $data = [];

    public function mount(Party $record, PartyAddress $address): void
    {
        abort_unless($address->party_id === $record->getKey(), 404);

        $this->party = $record;
        $this->address = $address;

        $this->form->fill($this->address->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(PartyAddressForm::pageSchema())
            ->statePath('data')
            ->model($this->address);
    }

    public function save(): void
    {
        $this->address->fill($this->form->getState());
        $this->address->save();

        Notification::make()
            ->success()
            ->title('Адрес обновлен')
            ->send();
    }

    public function getTitle(): string
    {
        return 'Адрес участника';
    }

    public function getHeading(): string
    {
        return 'Адрес участника';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [
            PartyResource::getUrl() => 'Участники',
            PartyResource::getUrl('edit', ['record' => $this->party]) => 'Редактирование',
            PartyResource::getUrl('address', ['record' => $this->party, 'address' => $this->address]) => 'Адрес',
        ];
    }

    public function getSubmitButtonLabel(): string
    {
        return 'Сохранить адрес';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')
                ->label('Удалить адрес')
                ->icon('heroicon-m-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->address->delete();

                    Notification::make()
                        ->success()
                        ->title('Адрес удален')
                        ->send();

                    $this->redirect(PartyResource::getUrl('edit', ['record' => $this->party]));
                }),
        ];
    }
}
