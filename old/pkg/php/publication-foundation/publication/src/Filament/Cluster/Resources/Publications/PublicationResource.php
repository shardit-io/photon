<?php

namespace Init\Publication\Filament\Cluster\Resources\Publications;

use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\Audit\HistoryTabConfig;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionReversibility;
use Init\Photon\Filament\EventSourcedPages;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Filament\Releases\PreviewModeToggle;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\Filament\TimeTravel\AsOfToggle;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\Command;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\DeletePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Commands\SendPublicationNotification;
use Init\Publication\Ext\PublicationFilamentExtRegistry;
use Init\Publication\Filament\Cluster\PublicationsCluster;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\CreatePublication as CreatePublicationPage;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication as EditPublicationPage;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\ListPublications;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\RevisionHistory as RevisionHistoryPage;
use Init\Publication\Filament\Cluster\Resources\Publications\Schemas\PublicationForm;
use Init\Publication\Filament\Cluster\Resources\Publications\Tables\PublicationsTable;
use Init\Publication\Filament\Support\InteractsWithPublicationFilamentAccess;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationPayload;
use UnitEnum;

class PublicationResource extends EventSourcedResource
{
    use InteractsWithPublicationFilamentAccess;

    protected static ?string $model = Publication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $cluster = PublicationsCluster::class;

    protected static ?string $slug = 'all';

    protected static ?string $navigationLabel = 'Все публикации';

    protected static string|UnitEnum|null $navigationGroup = 'Дополнительно';

    protected static ?int $navigationSort = 100;

    protected static ?string $modelLabel = 'Публикация';

    protected static ?string $pluralModelLabel = 'Публикации';

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->count();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->liveProjection()
            ->withTranslation()
            ->with(['summary.categories.term', 'summary.tags.term']);

        if ($entityCode = static::getScopedEntityCode()) {
            $query->where('entity_code', $entityCode);
        }

        $allowedEntityCodes = static::publicationFilamentAccess()->allowedEntityCodes();

        if ($allowedEntityCodes === []) {
            $query->whereRaw('1 = 0');

            return $query;
        }

        $query->whereIn('entity_code', $allowedEntityCodes);

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return PublicationForm::configure($schema, lockedEntityCode: static::getScopedEntityCode());
    }

    public static function table(Table $table): Table
    {
        return PublicationsTable::configure(
            $table,
            static::allowsMutationActions(),
            static::bulkActionDefinitions(),
        );
    }

    public static function getRelations(): array
    {
        return PublicationFilamentExtRegistry::getRelationManagers();
    }

    public static function eventSourcedPages(): EventSourcedPages
    {
        return EventSourcedPages::record(
            list: static::publicationListPageClass(),
            create: static::publicationCreatePageClass(),
            edit: static::publicationEditPageClass(),
            history: static::publicationRevisionHistoryPageClass(),
        );
    }

    public static function historyTab(): HistoryTabConfig
    {
        return HistoryTabConfig::make()
            ->versionState(fn (Publication $record): array => app(PublicationEventQuery::class)->editorState($record, surface: 'draft'))
            ->decorateRow(function (array $row, AuditEntry $entry, Publication $record): array {
                $availability = app(PublicationEventQuery::class)->restoreAvailability(
                    publicationId: (string) $record->getKey(),
                    eventId: (string) $entry->event_id,
                );

                return [
                    ...$row,
                    'label' => PublicationEventQuery::labelForHistoryEvent((string) $entry->event_type),
                    'restore_surface' => $availability['restore_surface'],
                    'restore_block_reason' => $availability['restore_block_reason'],
                    'is_restorable' => $availability['is_restorable'],
                ];
            })
            ->rowActions(fn ($page): array => [
                \Filament\Actions\Action::make('restoreRevision')
                    ->label('Restore')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (array $record): bool => (bool) ($record['is_restorable'] ?? false))
                    ->action(function (array $record) use ($page): void {
                        if (method_exists($page, 'restoreRevision')) {
                            $page->restoreRevision((string) $record['event_id']);
                        }
                    }),
            ]);
    }

    public static function allowsMutationActions(): bool
    {
        return true;
    }

    public static function readYourWritesSurface(): string
    {
        return 'publication.detail';
    }

    /**
     * @return array<int, BulkActionDefinition>
     */
    public static function bulkActionDefinitions(): array
    {
        return [
            BulkActionDefinition::make('publish')
                ->reversibility(BulkActionReversibility::stateOnly())
                ->operationDocumentKeys(fn (object $record, array $input): string => 'publications.'.(string) $record->entity_code)
                ->dispatchEach(PublishPublication::class, fn (object $record, array $input): Command => new PublishPublication(
                    aggregateId: (string) $record->getKey(),
                    expectedAggregateVersion: (int) ($record->current_aggregate_version ?? $record->version ?? 0),
                )),
            BulkActionDefinition::make('archive')
                ->reversibility(BulkActionReversibility::stateOnly())
                ->operationDocumentKeys(fn (object $record, array $input): string => 'publications.'.(string) $record->entity_code)
                ->dispatchEach(ArchivePublication::class, fn (object $record, array $input): Command => new ArchivePublication(
                    aggregateId: (string) $record->getKey(),
                    expectedAggregateVersion: (int) ($record->current_aggregate_version ?? $record->version ?? 0),
                )),
            BulkActionDefinition::make('delete')
                ->reversibility(BulkActionReversibility::stateOnly())
                ->operationDocumentKeys(fn (object $record, array $input): string => 'publications.'.(string) $record->entity_code)
                ->dispatchEach(DeletePublication::class, fn (object $record, array $input): Command => new DeletePublication(
                    aggregateId: (string) $record->getKey(),
                    expectedAggregateVersion: (int) ($record->current_aggregate_version ?? $record->version ?? 0),
                )),
            BulkActionDefinition::make('send-notification')
                ->confirmationFields(['template'])
                ->sharedValidator(SchemaValidator::for(['template'])->rules([
                    'template' => ['required', 'string', 'min:3'],
                ]))
                ->operationDocumentKeys(fn (object $record, array $input): string => 'publications.'.(string) $record->entity_code)
                ->reversibility(BulkActionReversibility::irreversible(
                    reason: 'Messages may already be delivered outside Photon.',
                    suggestedAction: 'Run a follow-up notification that corrects or supersedes the earlier message.',
                ))
                ->dispatchEach(SendPublicationNotification::class, fn (object $record, array $input): Command => new SendPublicationNotification(
                    publicationId: (string) $record->getKey(),
                    template: (string) $input['template'],
                    entityCode: (string) $record->entity_code,
                )),
        ];
    }

    public static function canViewAny(): bool
    {
        return static::publicationFilamentAccess()->canManageAnyPublication(static::getScopedEntityCode());
    }

    public static function canCreate(): bool
    {
        return static::publicationFilamentAccess()->canManageAnyPublication(static::getScopedEntityCode());
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Publication
            && static::publicationFilamentAccess()->canManageRecord($record);
    }

    public static function canView(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    /**
     * @return class-string<ListPublications>
     */
    protected static function publicationListPageClass(): string
    {
        return ListPublications::class;
    }

    /**
     * @return class-string<CreatePublicationPage>
     */
    protected static function publicationCreatePageClass(): string
    {
        return CreatePublicationPage::class;
    }

    /**
     * @return class-string<EditPublicationPage>
     */
    protected static function publicationEditPageClass(): string
    {
        return EditPublicationPage::class;
    }

    /**
     * @return class-string<RevisionHistoryPage>
     */
    protected static function publicationRevisionHistoryPageClass(): string
    {
        return RevisionHistoryPage::class;
    }

    public static function getScopedEntityCode(): ?string
    {
        return null;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new CreatePublication(
            aggregateId: $newId,
            entityCode: (string) ($data['entity_code'] ?? static::getScopedEntityCode()),
            slug: (string) $data['slug'],
            payload: static::payloadFromData($data),
            expectedAggregateVersion: 0,
        );
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        if (app(AsOfToggle::class)->activeFromRequest() !== null) {
            throw new \LogicException('Historical publication mode is read-only.');
        }

        $resolvedReleaseId = $data['_photon_resolved_release_id'] ?? app(PreviewModeToggle::class)->activeFromRequest();
        $resolvedReleaseId = is_string($resolvedReleaseId) && $resolvedReleaseId !== ''
            ? $resolvedReleaseId
            : null;

        return new SavePublicationDraft(
            aggregateId: (string) $record->getKey(),
            payload: static::payloadFromData($data),
            expectedAggregateVersion: (int) ($data['expected_aggregate_version'] ?? $record->current_aggregate_version ?? $record->version ?? 0),
            slug: (string) ($data['slug'] ?? $record->slug),
            releaseId: $resolvedReleaseId,
        );
    }

    public static function commandForDelete(Model $record): Command
    {
        return new ArchivePublication(
            aggregateId: (string) $record->getKey(),
            expectedAggregateVersion: (int) ($record->current_aggregate_version ?? $record->version ?? 0),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected static function payloadFromData(array $data): array
    {
        unset(
            $data['entity_code'],
            $data['slug'],
            $data['status'],
            $data['category_term_ids'],
            $data['tag_term_ids'],
            $data['expected_aggregate_version'],
            $data['current_payload_snapshot'],
            $data['_photon_resolved_release_id'],
        );

        return PublicationPayload::normalize($data);
    }

    public static function getUrlForEntity(string $entityCode, ?string $name = null, array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null): string
    {
        $resourceClass = GeneratedPublicationResourceRegistry::forEntity($entityCode);

        if ($resourceClass) {
            return $resourceClass::getUrl($name, $parameters, $isAbsolute, $panel, $tenant);
        }

        return static::getUrl($name, $parameters, $isAbsolute, $panel, $tenant);
    }

    public static function getUrl(
        ?string $name = null,
        array $parameters = [],
        bool $isAbsolute = true,
        ?string $panel = null,
        ?Model $tenant = null,
        bool $shouldGuessMissingParameters = false,
        ?string $configuration = null,
    ): string {
        $parameters = app(AsOfToggle::class)->applyToParameters($parameters);

        if (array_key_exists(AsOfToggle::QUERY_KEY, $parameters)) {
            unset($parameters[PreviewModeToggle::QUERY_KEY]);

            return parent::getUrl(
                $name,
                $parameters,
                $isAbsolute,
                $panel,
                $tenant,
                $shouldGuessMissingParameters,
                $configuration,
            );
        }

        return parent::getUrl(
            $name,
            app(PreviewModeToggle::class)->applyToParameters($parameters),
            $isAbsolute,
            $panel,
            $tenant,
            $shouldGuessMissingParameters,
            $configuration,
        );
    }
}
