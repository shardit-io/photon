<?php

namespace Init\Spatie\MediaLibrary;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('init-spatie-medialibrary')
            ->hasMigration('create_media_table');
    }

    public function packageRegistered(): void
    {
        $this->configureFilamentUploadComponent();
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    private function configureFilamentUploadComponent()
    {
        if (! class_exists(FileUpload::class)) {
            return;
        }

        if (! class_exists(SpatieMediaLibraryFileUpload::class)) {
            return;
        }

        SpatieMediaLibraryFileUpload::configureUsing(function (SpatieMediaLibraryFileUpload $component): void {
            $component->reorderUploadedFilesUsing(static function (SpatieMediaLibraryFileUpload $component, ?Model $record, array $rawState): array {
                $uuids = collect($rawState)
                    ->filter(fn(mixed $value): bool => is_string($value) && filled($value))
                    ->values()
                    ->all();

                if (blank($uuids)) {
                    return $rawState;
                }

                $mediaClass = ($record && method_exists($record, 'getMediaModel')) ? $record->getMediaModel() : null;
                $mediaClass ??= config('media-library.media_model', Media::class);

                $mappedIds = $mediaClass::query()
                    ->whereIn('uuid', $uuids)
                    ->pluck(app($mediaClass)->getKeyName(), 'uuid')
                    ->all();

                $ids = array_values(array_filter(array_map(
                    static fn(string $uuid): string|int|null => $mappedIds[$uuid] ?? null,
                    $uuids,
                )));

                if (filled($ids)) {
                    $mediaClass::setNewOrder($ids);
                }

                return $rawState;
            });
        });
    }
}
