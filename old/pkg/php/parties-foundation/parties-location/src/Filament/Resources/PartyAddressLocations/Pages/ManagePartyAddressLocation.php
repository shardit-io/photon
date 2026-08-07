<?php

namespace Init\Parties\Location\Filament\Resources\PartyAddressLocations\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Init\Locations\Models\Location;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Filament\Cluster\Resources\Parties\Schemas\PartyAddressForm;
use Init\Parties\Location\Actions\ResolvePartyAddressLocationAction;
use Init\Parties\Location\Filament\Resources\PartyAddressLocations\PartyAddressLocationResource;
use Init\Parties\Location\Filament\Resources\PartyAddressLocations\Schemas\PartyAddressLocationManageForm;
use Init\Parties\Location\Models\PartyAddressLocation;
use Init\Parties\Location\Support\PartyAddressLocationPresenter;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyAddress;

class ManagePartyAddressLocation extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = PartyAddressLocationResource::class;

    protected string $view = 'parties-location::filament.resources.party-address-locations.pages.manage-party-address-location';

    public Party $party;

    public PartyAddress $address;

    public ?PartyAddressLocation $locationBinding = null;

    public ?array $data = [];

    public function mount(Party $party, PartyAddress $address): void
    {
        abort_unless($address->party_id === $party->getKey(), 404);

        $this->party = $party;
        $this->address = $address;
        $this->locationBinding = $address->locationBinding()->with('location.country')->first();

        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return PartyAddressLocationManageForm::configure($schema)
            ->statePath('data')
            ->model($this->locationBinding ?? PartyAddressLocation::class);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $locId = $data['loc_id'] ?? null;

        if (blank($locId)) {
            if ($this->locationBinding) {
                $this->locationBinding->delete();
            }

            $this->locationBinding = null;
            $this->fillForm();

            Notification::make()
                ->success()
                ->title('Локация адреса очищена')
                ->send();

            return;
        }

        $binding = $this->locationBinding ?? new PartyAddressLocation();
        $binding->party_address_id = $this->address->getKey();
        $binding->loc_id = $locId;
        $binding->save();

        $this->locationBinding = $binding->fresh(['location.country']);
        $this->fillForm();

        Notification::make()
            ->success()
            ->title($binding->wasRecentlyCreated ? 'Локация адреса привязана' : 'Локация адреса обновлена')
            ->send();
    }

    public function getTitle(): string
    {
        return 'Локация адреса';
    }

    public function getHeading(): string
    {
        return 'Локация адреса';
    }

    public function getSubheading(): ?string
    {
        $parts = array_filter([
            PartyAddressForm::itemLabel($this->address->attributesToArray()),
            $this->coordinatesLabel(),
        ]);

        return filled($parts) ? implode(' · ', $parts) : null;
    }

    public function getBreadcrumbs(): array
    {
        return [
            PartyResource::getUrl() => 'Участники',
            PartyResource::getUrl('edit', ['record' => $this->party]) => 'Редактирование',
            PartyResource::getUrl('address', ['record' => $this->party, 'address' => $this->address]) => 'Адрес',
            static::getResource()::getUrl('address', ['party' => $this->party, 'address' => $this->address]) => 'Локация',
        ];
    }

    public function getSubmitButtonLabel(): string
    {
        return 'Сохранить локацию';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resolveByCoordinates')
                ->label('Переопределить по координатам')
                ->icon('heroicon-m-map-pin')
                ->color('gray')
                ->action(function (): void {
                    $location = app(ResolvePartyAddressLocationAction::class)->execute((string) $this->address->getKey());

                    if (! $location instanceof Location) {
                        Notification::make()
                            ->warning()
                            ->title('Локация не определена')
                            ->body('У адреса нет координат или по ним ничего не найдено.')
                            ->send();

                        return;
                    }

                    $this->form->fill([
                        'loc_id' => $location->getKey(),
                    ]);

                    Notification::make()
                        ->success()
                        ->title('Локация подставлена в форму')
                        ->body(sprintf(
                            'Выбрана "%s". Нажмите "Сохранить локацию", чтобы применить изменение.',
                            PartyAddressLocationPresenter::locationOptionLabel($location),
                        ))
                        ->send();
                }),
        ];
    }

    protected function fillForm(): void
    {
        $this->form->model($this->locationBinding ?? PartyAddressLocation::class);
        $this->form->fill($this->getFormState());
    }

    protected function getFormState(): array
    {
        return [
            'loc_id' => $this->locationBinding?->loc_id,
        ];
    }

    protected function coordinatesLabel(): ?string
    {
        if ($this->address->latitude === null || $this->address->longitude === null) {
            return null;
        }

        return sprintf('%s, %s', $this->address->latitude, $this->address->longitude);
    }
}
