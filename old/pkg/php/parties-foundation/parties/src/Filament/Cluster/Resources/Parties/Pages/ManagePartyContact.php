<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Redirect;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Filament\Cluster\Resources\Parties\Schemas\PartyContactForm;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyContact;

class ManagePartyContact extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = PartyResource::class;

    protected string $view = 'parties::filament.resources.parties.pages.manage-party-subject';

    public Party $party;

    public PartyContact $contact;

    public ?array $data = [];

    public function mount(Party $record, PartyContact $contact): void
    {
        abort_unless($contact->party_id === $record->getKey(), 404);

        $this->party = $record;
        $this->contact = $contact;

        $this->form->fill($this->contact->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(PartyContactForm::pageSchema())
            ->statePath('data')
            ->model($this->contact);
    }

    public function save(): void
    {
        $this->contact->fill($this->form->getState());
        $this->contact->save();

        Notification::make()
            ->success()
            ->title('Контакт обновлен')
            ->send();
    }

    public function getTitle(): string
    {
        return 'Контакт участника';
    }

    public function getHeading(): string
    {
        return 'Контакт участника';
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
            PartyResource::getUrl('contact', ['record' => $this->party, 'contact' => $this->contact]) => 'Контакт',
        ];
    }

    public function getSubmitButtonLabel(): string
    {
        return 'Сохранить контакт';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')
                ->label('Удалить контакт')
                ->icon('heroicon-m-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->contact->delete();

                    Notification::make()
                        ->success()
                        ->title('Контакт удален')
                        ->send();

                    $this->redirect(PartyResource::getUrl('edit', ['record' => $this->party]));
                }),
        ];
    }
}
