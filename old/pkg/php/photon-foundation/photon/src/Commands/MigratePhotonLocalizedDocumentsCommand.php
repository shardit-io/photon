<?php

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Models\PhotonDocument;
use Init\Photon\Support\PhotonLocalizedDocument;

class MigratePhotonLocalizedDocumentsCommand extends Command
{
    protected $signature = 'photon:migrate-localized-documents {--dry-run : Inspect and report without writing changes}';

    protected $description = 'Normalize Photon documents to a shared tree with localized values. Legacy profile revisions stay read-only.';

    public function __construct(
        protected PhotonLocalizedDocument $localizedDocument,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $documents = $this->migrateDatabaseDocuments($dryRun);
        $revisions = $this->migrateProfileRevisions($dryRun);

        $this->info(sprintf(
            'Photon localization migration %s. Documents: %d. Revisions: %d.',
            $dryRun ? 'inspected' : 'completed',
            $documents,
            $revisions,
        ));

        return self::SUCCESS;
    }

    protected function defaultLocale(): string
    {
        $normalized = strtolower(trim((string) config('app.fallback_locale', config('app.locale', 'en'))));

        return $normalized !== '' ? $normalized : 'en';
    }

    protected function migrateDatabaseDocuments(bool $dryRun): int
    {
        if (! Schema::hasTable('photon_documents')) {
            return 0;
        }

        $updated = 0;
        $defaultLocale = $this->defaultLocale();

        PhotonDocument::query()
            ->orderBy('document_key')
            ->get()
            ->groupBy('document_key')
            ->each(function ($records, string $documentKey) use (&$updated, $dryRun, $defaultLocale): void {
                $canonical = $this->canonicalDocumentFromRecords($records->all(), $defaultLocale);

                if ($canonical === null) {
                    return;
                }

                $defaultProjection = $this->localizedDocument->projectDocument(
                    $canonical,
                    $defaultLocale,
                    $defaultLocale,
                );
                $currentDefaultRecord = $records->firstWhere('locale', $defaultLocale) ?? $records->first();

                if (! $currentDefaultRecord instanceof PhotonDocument) {
                    return;
                }

                $normalizedName = (string) ($defaultProjection['name'] ?? $currentDefaultRecord->name);
                $normalizedRoute = (string) ($canonical['route'] ?? $currentDefaultRecord->route);
                $hasDiff = $records->count() !== 1
                    || $currentDefaultRecord->locale !== $defaultLocale
                    || ! is_array($currentDefaultRecord->document)
                    || json_encode($currentDefaultRecord->document, JSON_THROW_ON_ERROR) !== json_encode($canonical, JSON_THROW_ON_ERROR)
                    || $currentDefaultRecord->name !== $normalizedName
                    || $currentDefaultRecord->route !== $normalizedRoute;

                if (! $hasDiff) {
                    return;
                }

                $updated++;

                if ($dryRun) {
                    return;
                }

                $uuid = is_string($currentDefaultRecord->uuid) && $currentDefaultRecord->uuid !== ''
                    ? $currentDefaultRecord->uuid
                    : (string) Str::uuid();

                $record = PhotonDocument::query()->updateOrCreate(
                    [
                        'document_key' => $documentKey,
                        'locale' => $defaultLocale,
                    ],
                    [
                        'uuid' => $uuid,
                        'name' => $normalizedName,
                        'route' => $normalizedRoute,
                        'document' => $canonical,
                    ],
                );

                PhotonDocument::query()
                    ->where('document_key', $documentKey)
                    ->where('id', '!=', $record->id)
                    ->delete();
            });

        return $updated;
    }

    protected function migrateProfileRevisions(bool $dryRun): int
    {
        return 0;
    }

    /**
     * @param  list<PhotonDocument>  $records
     * @return array<string, mixed>|null
     */
    protected function canonicalDocumentFromRecords(array $records, string $defaultLocale): ?array
    {
        if ($records === []) {
            return null;
        }

        if (
            count($records) === 1
            && is_array($records[0]->document)
            && ! array_key_exists('locales', $records[0]->document)
        ) {
            return $this->localizedDocument->canonicalizeDocument($records[0]->document, $defaultLocale);
        }

        $localizedDocuments = [];

        foreach ($records as $record) {
            if (! is_array($record->document)) {
                continue;
            }

            if (is_array($record->document['locales'] ?? null)) {
                foreach ((array) $record->document['locales'] as $locale => $document) {
                    if (! is_string($locale) || ! is_array($document)) {
                        continue;
                    }

                    $normalizedLocale = strtolower(trim($locale));
                    $localizedDocuments[$normalizedLocale !== '' ? $normalizedLocale : $defaultLocale] = $document;
                }

                continue;
            }

            $locale = is_string($record->locale) && trim($record->locale) !== ''
                ? strtolower(trim($record->locale))
                : $defaultLocale;

            if ($record->locale === $defaultLocale && count($records) === 1) {
                return $this->localizedDocument->canonicalizeDocument($record->document, $defaultLocale);
            }

            $localizedDocuments[$locale] = $this->localizedDocument->projectDocument(
                $this->localizedDocument->canonicalizeDocument($record->document, $defaultLocale) ?? $record->document,
                $locale,
                $defaultLocale,
            );
        }

        if ($localizedDocuments === []) {
            return null;
        }

        return $this->localizedDocument->mergeLocaleDocuments($localizedDocuments, $defaultLocale);
    }
}
