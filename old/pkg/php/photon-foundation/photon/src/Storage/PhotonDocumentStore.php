<?php

namespace Init\Photon\Storage;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAssetResolver;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Models\PhotonDocument;
use Init\Photon\Registry\PhotonDocumentRegistry;
use Init\Photon\Support\PhotonLocalizedDocument;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceStore;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

class PhotonDocumentStore
{
    public function __construct(
        protected PhotonDocumentRegistry $documentRegistry,
        protected PhotonAssetResolver $assetResolver,
        protected PhotonWorkspaceContext $workspaceContext,
        protected PhotonWorkspaceStore $workspaceStore,
        protected PhotonWorkspaceVersioningBridge $versioningBridge,
        protected PhotonLocalizedDocument $localizedDocument,
    ) {
    }

    public function find(string $key, ?string $locale = null, ?PhotonWorkspace $workspace = null): ?PhotonDocumentData
    {
        $workspace ??= $this->workspaceContext->current();
        $resolvedLocale = $this->normalizeLocale($locale ?? $this->currentLocale());
        $defaultLocale = $this->defaultLocale();

        if ($this->versioningBridge->usesProfileVersioning($workspace) || ! $workspace->isDefault()) {
            $payload = $this->resolveWorkspaceDocumentPayload($workspace, $key);

            if (is_array($payload)) {
                return PhotonDocumentData::createFromPayload(
                    $this->localizedDocument->projectDocument(
                        $payload,
                        $resolvedLocale,
                        $defaultLocale,
                    ),
                );
            }

            return $this->documentRegistry->find($key);
        }

        if (Schema::hasTable('photon_documents')) {
            $payload = $this->resolveCanonicalDatabaseDocument($key);

            if ($payload !== null) {
                return PhotonDocumentData::createFromPayload(
                    $this->localizedDocument->projectDocument(
                        $payload,
                        $resolvedLocale,
                        $defaultLocale,
                    ),
                );
            }
        }

        return $this->documentRegistry->find($key);
    }

    /**
     * @return array<string, PhotonDocumentData>
     */
    public function all(?string $locale = null, ?PhotonWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspaceContext->current();
        $requestedLocale = $this->normalizeLocale($locale ?? $this->currentLocale());
        $defaultLocale = $this->defaultLocale();

        if ($this->versioningBridge->usesProfileVersioning($workspace) || ! $workspace->isDefault()) {
            $documents = [];
            $shadowedRoutes = [];

            foreach ($this->workspaceStore->allForPrefix($workspace, 'document:') as $dataKey => $payload) {
                $key = Str::after($dataKey, 'document:');

                if (str_starts_with($key, 'site:')) {
                    continue;
                }

                $payload = $this->localizedDocument->canonicalizeDocument($payload, $defaultLocale) ?? $payload;
                $document = PhotonDocumentData::createFromPayload(
                    $this->localizedDocument->projectDocument(
                        $payload,
                        $requestedLocale,
                        $defaultLocale,
                    ),
                );
                $documents[$key] = $document;
                $shadowedRoutes[$this->normalizeRouteKey($document->route)] = true;
            }

            foreach ($this->documentRegistry->all() as $key => $document) {
                if (isset($shadowedRoutes[$this->normalizeRouteKey($document->route)])) {
                    continue;
                }

                $documents[$key] = $document;
            }

            return $documents;
        }

        $documents = $this->documentRegistry->all();

        if (! Schema::hasTable('photon_documents')) {
            return $documents;
        }

        PhotonDocument::query()
            ->orderBy('route')
            ->get()
            ->groupBy('document_key')
            ->each(function ($records, string $key) use (&$documents, $requestedLocale, $defaultLocale): void {
                if (str_starts_with($key, 'site:')) {
                    return;
                }

                $canonical = $this->resolveCanonicalDatabaseDocument($key);

                if (is_array($canonical) && $canonical !== []) {
                    $documents[$key] = PhotonDocumentData::createFromPayload(
                        $this->localizedDocument->projectDocument(
                            $canonical,
                            $requestedLocale,
                            $defaultLocale,
                        ),
                    );
                }
            });

        return $documents;
    }

    /**
     * @param array<string, mixed>|PhotonDocumentData $document
     */
    public function save(string $key, array|PhotonDocumentData $document, ?string $locale = null, ?PhotonWorkspace $workspace = null): PhotonDocumentData
    {
        $workspace ??= $this->workspaceContext->current();
        $payload = $document instanceof PhotonDocumentData
            ? $document
            : PhotonDocumentData::createFromPayload($document);
        $resolvedLocale = $this->normalizeLocale($locale ?? $this->currentLocale());
        $defaultLocale = $this->defaultLocale();

        if ($this->versioningBridge->usesProfileVersioning($workspace) || ! $workspace->isDefault()) {
            $existingPayload = $this->resolveWorkspaceDocumentPayload($workspace, $key) ?? [];

            $canonicalPayload = $this->localizedDocument->mergeDocumentForLocale(
                $existingPayload,
                $payload->toArray(),
                $resolvedLocale,
            );

            $this->workspaceStore->put(
                $workspace,
                $this->workspaceDocumentKey($key),
                $canonicalPayload,
            );

            return PhotonDocumentData::createFromPayload(
                $this->localizedDocument->projectDocument(
                    $canonicalPayload,
                    $resolvedLocale,
                    $defaultLocale,
                ),
            );
        }

        if (! Schema::hasTable('photon_documents')) {
            return $payload;
        }

        $canonicalPayload = $this->localizedDocument->mergeDocumentForLocale(
            $this->resolveCanonicalDatabaseDocument($key) ?? [],
            $payload->toArray(),
            $resolvedLocale,
        );
        $defaultProjection = $this->localizedDocument->projectDocument(
            $canonicalPayload,
            $defaultLocale,
            $defaultLocale,
        );

        $record = PhotonDocument::query()->updateOrCreate(
            [
                'document_key' => $key,
                'locale' => $defaultLocale,
            ],
            [
                'name' => (string) ($defaultProjection['name'] ?? $payload->name),
                'route' => (string) ($canonicalPayload['route'] ?? $payload->route),
                'document' => $canonicalPayload,
            ],
        );

        PhotonDocument::query()
            ->where('document_key', $key)
            ->where('locale', '!=', $defaultLocale)
            ->delete();

        if (blank($record->uuid)) {
            $uuid = (string) Str::uuid();

            PhotonDocument::query()
                ->where('document_key', $key)
                ->where('locale', $defaultLocale)
                ->whereNull('uuid')
                ->update([
                    'uuid' => $uuid,
                ]);

            $record->forceFill([
                'uuid' => $uuid,
            ]);
        }

        $resolvedPayload = $this->assetResolver->resolve(
            PhotonDocumentData::createFromPayload(
                $this->localizedDocument->projectDocument(
                    $canonicalPayload,
                    $resolvedLocale,
                    $defaultLocale,
                ),
            ),
            $record,
        );
        $storedCanonicalPayload = $this->localizedDocument->mergeDocumentForLocale(
            $canonicalPayload,
            $resolvedPayload->toArray(),
            $resolvedLocale,
        );
        $storedDefaultProjection = $this->localizedDocument->projectDocument(
            $storedCanonicalPayload,
            $defaultLocale,
            $defaultLocale,
        );

        $record->forceFill([
            'locale' => $defaultLocale,
            'name' => (string) ($storedDefaultProjection['name'] ?? $resolvedPayload->name),
            'route' => (string) ($canonicalPayload['route'] ?? $resolvedPayload->route),
            'document' => $storedCanonicalPayload,
        ])->save();

        return $resolvedPayload;
    }
    protected function currentLocale(): string
    {
        return $this->normalizeLocale((string) config('app.locale', 'en'));
    }

    protected function defaultLocale(): string
    {
        return $this->normalizeLocale((string) config('app.fallback_locale', config('app.locale', 'en')));
    }

    protected function normalizeLocale(string $locale): string
    {
        $normalized = Str::of($locale)->trim()->lower()->value();

        return $normalized !== '' ? $normalized : 'en';
    }

    protected function workspaceDocumentKey(string $key): string
    {
        return 'document:' . $key;
    }

    protected function normalizeRouteKey(string $route): string
    {
        $normalized = '/' . trim($route, '/');

        return $normalized === '//' ? '/' : $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveWorkspaceDocumentPayload(
        PhotonWorkspace $workspace,
        string $key,
    ): ?array {
        $payload = $this->workspaceStore->get($workspace, $this->workspaceDocumentKey($key));

        return is_array($payload)
            ? ($this->localizedDocument->canonicalizeDocument($payload, $this->defaultLocale()) ?? $payload)
            : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveCanonicalDatabaseDocument(string $key): ?array
    {
        $record = PhotonDocument::query()
            ->where('document_key', $key)
            ->where('locale', $this->defaultLocale())
            ->first();

        if (! $record instanceof PhotonDocument || ! is_array($record->document)) {
            return null;
        }

        return $this->localizedDocument->canonicalizeDocument($record->document, $this->defaultLocale());
    }
}
