<?php

namespace Init\Parties\Membership\Filament\Resources\Memberships\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;
use Init\Parties\Membership\Models\PartyUserMembership;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Membership\Filament\Resources\Memberships\PartyUserMembershipResource;
use Init\Parties\Membership\Filament\Resources\Memberships\Schemas\PartyUserMembershipManageForm;
use Init\Parties\Models\Party;

class ManagePartyUserMemberships extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = PartyUserMembershipResource::class;

    protected string $view = 'parties-membership::filament.resources.memberships.pages.manage-party-user-memberships';

    public Party $party;

    public ?array $data = [];

    public function mount(Party $party): void
    {
        $party->load([
            'organizationProfile',
            'personProfile',
            'userMemberships.user',
        ]);

        $this->party = $party;

        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return PartyUserMembershipManageForm::configure($schema)
            ->statePath('data')
            ->model($this->party);
    }

    public function save(): void
    {
        $this->form->getState();
        $this->form->model($this->party)->saveRelationships();

        $this->party->load([
            'organizationProfile',
            'personProfile',
            'userMemberships.user',
        ]);

        $this->fillForm();

        Notification::make()
            ->success()
            ->title('Пользователи участника обновлены')
            ->send();
    }

    public function getTitle(): string
    {
        return 'Пользователи участника';
    }

    public function getHeading(): string
    {
        return 'Пользователи участника';
    }

    public function getSubheading(): ?string
    {
        return PartyUserMembershipResource::getPartyLabel($this->party);
    }

    public function getBreadcrumbs(): array
    {
        return [
            PartyResource::getUrl() => 'Участники',
            PartyResource::getUrl('edit', ['record' => $this->party]) => 'Редактирование',
            PartyUserMembershipResource::getUrl('party', ['party' => $this->party]) => 'Пользователи',
        ];
    }

    public function getSubmitButtonLabel(): string
    {
        return 'Сохранить команду';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allMemberships')
                ->label('Таблица доступов')
                ->icon('heroicon-m-queue-list')
                ->color('gray')
                ->url(PartyUserMembershipResource::getUrl()),
        ];
    }

    protected function fillForm(): void
    {
        $this->form->model($this->party);
        $this->form->fill($this->getFormState());
    }

    protected function getFormState(): array
    {
        return [
            'userMemberships' => $this->party->userMemberships
                ->map(fn(PartyUserMembership $membership): array => [
                    'id' => $membership->getKey(),
                    'user_id' => $membership->user_id,
                    'role' => $membership->role?->value ?? $membership->getRawOriginal('role') ?? PartyUserMembershipRole::MEMBER->value,
                    'status' => $membership->status?->value ?? $membership->getRawOriginal('status') ?? PartyUserMembershipStatus::ACTIVE->value,
                    'meta' => $membership->meta,
                ])
                ->values()
                ->all(),
        ];
    }
}
