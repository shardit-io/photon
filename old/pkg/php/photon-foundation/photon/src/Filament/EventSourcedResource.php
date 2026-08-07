<?php

declare(strict_types=1);

namespace Init\Photon\Filament;

use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Init\Core\Filament\Resource as CoreFilamentResource;
use Init\Photon\Filament\Audit\HistoryTabConfig;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\InlineEdit\InlineEditCommand;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\Command;

abstract class EventSourcedResource extends CoreFilamentResource
{
    public static function eventSourcedPages(): EventSourcedPages
    {
        throw new \LogicException(sprintf('Resource [%s] must override eventSourcedPages().', static::class));
    }

    public static function historyTab(): HistoryTabConfig
    {
        return HistoryTabConfig::make();
    }

    /**
     * Map Filament form data and a pre-generated aggregate ID to a Create command.
     */
    abstract public static function commandForCreate(array $data, string $newId): Command;

    /**
     * Map Filament form data and the existing record to an Update command.
     */
    abstract public static function commandForUpdate(Model $record, array $data): Command;

    /**
     * Map the existing record to a Delete command.
     */
    abstract public static function commandForDelete(Model $record): Command;

    /**
     * @return array<int, BulkActionDefinition>
     */
    public static function bulkActionDefinitions(): array
    {
        return [];
    }

    public static function sharedValidator(): ?SchemaValidator
    {
        return null;
    }

    /**
     * @return array<string, InlineEditCommand>
     */
    public static function inlineEditCommands(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        $pages = static::eventSourcedPages();
        $historyPage = $pages->historyPageClass(static::class);
        $routes = [
            'edit' => $pages->editPage::route($pages->isSingleton() ? '/' : '/{record}/edit'),
            'history' => $historyPage::route($pages->isSingleton() ? '/history' : '/{record}/history'),
        ];

        if ($pages->listPage !== null) {
            $routes = ['index' => $pages->listPage::route('/')] + $routes;
        }

        if ($pages->createPage !== null) {
            $routes = array_slice($routes, 0, 1, true)
                + ['create' => $pages->createPage::route('/create')]
                + array_slice($routes, 1, null, true);
        }

        return $routes;
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        $pages = static::eventSourcedPages();

        return $page->generateNavigationItems([
            $pages->editPage,
            $pages->historyPageClass(static::class),
        ]);
    }

    /**
     * Stable aggregate-type hint for generic file-finalization workflows.
     * Resources may override when the projection model basename differs from
     * the write-side aggregate type.
     */
    public static function fileUploadAggregateType(): string
    {
        /** @var class-string<Model> $model */
        $model = static::getModel();

        return (string) Str::of(class_basename($model))
            ->snake()
            ->replace('_view', '');
    }

    public static function readYourWritesSurface(): string
    {
        return static::class.':detail';
    }
}
