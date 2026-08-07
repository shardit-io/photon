<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Pages\Concerns\HasRelationManagers;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Init\Parties\Listing\Enums\PartyListingStatus;
use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;
use Init\Parties\Listing\Filament\Resources\Listings\Schemas\ListingForm;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Support\PartyListingSubjectPresenter;
use Init\Parties\Listing\Support\TranslatableLocales;
use Init\Parties\Models\Party;

abstract class ManageSubjectListing extends Page implements HasForms
{
    use InteractsWithForms;
    use HasRelationManagers;

    protected static string $resource = PartyListingResource::class;

    public Party $party;

    public ?PartyListing $listing = null;

    public ?array $data = [];

    public string $subjectType;

    public string $subjectId;

    protected function bootListingPage(Party $party, Model $subject): void
    {
        $this->party = $party;
        $this->subjectType = $subject::class;
        $this->subjectId = (string) $subject->getKey();
        $this->listing = $subject->listing()->with('terms')->first();

        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return ListingForm::configure($schema)
            ->statePath('data')
            ->model($this->listing ?? PartyListing::class);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        if ($this->listing) {
            $this->listing->fill($data);
        } else {
            $this->listing = new PartyListing($data);
            $this->listing->subject()->associate($this->getSubject());
            $this->listing->status ??= PartyListingStatus::DRAFT;
        }

        $this->listing->save();

        $this->form->model($this->listing)->saveRelationships();

        $this->listing->load('terms');
        $this->fillForm();

        Notification::make()
            ->success()
            ->title($this->listing->wasRecentlyCreated ? 'Объявление создано' : 'Объявление обновлено')
            ->send();
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function content(Schema $schema): Schema
    {
        $components = [
            $this->getFormContentComponent(),
        ];

        if ($this->hasRecord()) {
            $components[] = $this->getRelationManagersContentComponent();
        }

        return $schema
            ->components($components);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())
                    ->key('form-actions'),
            ]);
    }

    public function getSubmitButtonLabel(): string
    {
        return $this->listing ? 'Сохранить объявление' : 'Создать объявление';
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label($this->getSubmitButtonLabel())
                ->submit('save'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allListings')
                ->label('Таблица объявлений')
                ->icon('heroicon-m-queue-list')
                ->color('gray')
                ->url(PartyListingResource::getUrl()),

            Action::make('delete')
                ->label('Удалить объявление')
                ->icon('heroicon-m-trash')
                ->color('danger')
                ->visible(filled($this->listing))
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->listing?->delete();
                    $this->listing = null;
                    $this->fillForm();

                    Notification::make()
                        ->success()
                        ->title('Объявление удалено')
                        ->send();
                }),
        ];
    }

    protected function fillForm(): void
    {
        $this->form->model($this->listing ?? PartyListing::class);
        $this->form->fill($this->getFormState());
    }

    protected function getFormState(): array
    {
        if (! $this->listing) {
            $translationState = ListingForm::translationState(null);
            $translationState[TranslatableLocales::primary()]['display_name'] = PartyListingSubjectPresenter::subjectLabel($this->getSubject());

            return [
                'status' => PartyListingStatus::DRAFT->value,
                'terms' => [],
                'slug' => null,
                ...$translationState,
            ];
        }

        return [
            ...$this->listing->attributesToArray(),
            'status' => $this->listing->status?->value ?? $this->listing->getRawOriginal('status'),
            'terms' => $this->listing->terms()->pluck('taxonomy_terms.id')->all(),
            ...ListingForm::translationState($this->listing),
        ];
    }

    protected function getSubject(): Model
    {
        /** @var class-string<Model> $subjectType */
        $subjectType = $this->subjectType;

        return $subjectType::query()->findOrFail($this->subjectId);
    }

    public function getRecord(): Model
    {
        abort_unless($this->listing instanceof Model, 404);

        return $this->listing;
    }

    public function hasRecord(): bool
    {
        return filled($this->listing);
    }
}
