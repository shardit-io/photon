<?php

namespace Init\Photon\ProfileSeeding;

use Illuminate\Contracts\Foundation\Application;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Site\Services\PhotonSiteManager;
use Init\Photon\Support\PhotonLocalizedDocument;
use Throwable;

class PhotonProfileSeedSnapshotFactory
{
    public function __construct(
        protected PhotonPageManager $pageManager,
        protected PhotonSiteManager $siteManager,
        protected Application $app,
        protected PhotonLocalizedDocument $localizedDocument,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $originalLocale = $this->app->getLocale();
        $pageDocuments = [];
        $siteSettings = [];
        $siteRegionDocuments = [];
        $siteSeoTitle = null;

        try {
            foreach ($this->resolveLocales() as $locale) {
                $this->app->setLocale($locale);

                $site = $this->siteManager->resolve();
                $siteSettings = $siteSettings !== [] ? $siteSettings : (array) ($site['settings'] ?? []);

                foreach ((array) ($site['regions'] ?? []) as $regionKey => $region) {
                    if (! is_string($regionKey) || ! is_array($region)) {
                        continue;
                    }

                    $document = $region['document'] ?? null;

                    if (! is_array($document)) {
                        continue;
                    }

                    $siteRegionDocuments[$regionKey][$locale] = $document;
                }

                foreach ($this->pageManager->catalog() as $page) {
                    $route = $this->resolveConcreteRoute($page);

                    if ($route === null) {
                        continue;
                    }

                    $resolved = $this->pageManager->resolveByPath($route);

                    if (! is_array($resolved)) {
                        continue;
                    }

                    $pageKey = is_string($resolved['page']['key'] ?? null)
                        ? (string) $resolved['page']['key']
                        : null;

                    if ($pageKey === null || $pageKey === '') {
                        continue;
                    }

                    $document = $this->normalizeDocumentPayload($resolved['document'] ?? null);

                    if ($document === null) {
                        continue;
                    }

                    $pageDocuments[$pageKey]['documents'][$locale] = $document;
                    $pageDocuments[$pageKey]['settings'] ??= $this->normalizePageSettings($resolved['pageSettings'] ?? null);
                    $pageDocuments[$pageKey]['resources'] ??= is_array($resolved['resources'] ?? null)
                        ? (array) $resolved['resources']
                        : [];
                    $pageDocuments[$pageKey]['seo'] ??= [
                        'page' => [
                            'title' => $document['name'] ?? (string) ($resolved['page']['name'] ?? $pageKey),
                        ],
                        'template' => [],
                        'record' => [],
                    ];

                    if ($this->normalizeRoute($route) === '/' && $siteSeoTitle === null) {
                        $siteSeoTitle = is_string($document['name'] ?? null)
                            ? (string) $document['name']
                            : (string) ($resolved['page']['name'] ?? 'Website');
                    }
                }
            }
        } finally {
            $this->app->setLocale($originalLocale);
        }

        return [
            'pages' => array_map(
                fn (array $page): array => [
                    'document' => $this->localizedDocument->mergeLocaleDocuments(
                        (array) ($page['documents'] ?? []),
                        strtolower((string) config('app.fallback_locale', config('app.locale', 'en'))),
                    ),
                    'settings' => (array) ($page['settings'] ?? []),
                    'resources' => (array) ($page['resources'] ?? []),
                    'seo' => (array) ($page['seo'] ?? []),
                ],
                $pageDocuments,
            ),
            'site' => [
                'regions' => array_map(
                    fn (array $region): array => [
                        'document' => $this->localizedDocument->mergeLocaleDocuments(
                            $region,
                            strtolower((string) config('app.fallback_locale', config('app.locale', 'en'))),
                        ),
                    ],
                    $siteRegionDocuments,
                ),
                'settings' => $siteSettings,
            ],
            'seo' => $siteSeoTitle !== null
                ? [
                    'site' => [
                        'title' => $siteSeoTitle,
                    ],
                ]
                : [],
            'settings' => [],
            'meta' => [
                'seededBy' => static::class,
                'seededAt' => now()->toISOString(),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function resolveLocales(): array
    {
        $locales = [];
        $translatableLocalesClass = 'Init\\Settings\\Support\\TranslatableLocales';

        if (class_exists($translatableLocalesClass)) {
            try {
                $definitions = $translatableLocalesClass::definitions();

                foreach ($definitions as $definition) {
                    $locale = is_array($definition) ? ($definition['code'] ?? null) : null;

                    if (is_string($locale) && trim($locale) !== '') {
                        $locales[] = strtolower(trim($locale));
                    }
                }
            } catch (Throwable) {
                // Fall back to app locale defaults below.
            }
        }

        $locales[] = strtolower((string) config('app.locale', 'en'));
        $locales[] = strtolower((string) config('app.fallback_locale', config('app.locale', 'en')));

        return array_values(array_unique(array_filter($locales, static fn (string $locale): bool => $locale !== '')));
    }

    /**
     * @param array<string, mixed> $page
     */
    protected function resolveConcreteRoute(array $page): ?string
    {
        if (($page['canOpen'] ?? false) !== true) {
            return null;
        }

        $route = is_string($page['navigationRoute'] ?? null)
            ? (string) $page['navigationRoute']
            : (is_string($page['route'] ?? null) ? (string) $page['route'] : null);

        if ($route === null || trim($route) === '' || str_contains($route, '{')) {
            return null;
        }

        return $this->normalizeRoute($route);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function normalizeDocumentPayload(mixed $document): ?array
    {
        if ($document instanceof PhotonDocumentData) {
            return $document->toArray();
        }

        return is_array($document) ? $document : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function normalizePageSettings(mixed $pageSettings): array
    {
        if (! is_array($pageSettings)) {
            return [
                'page' => [],
                'template' => [],
                'record' => [],
            ];
        }

        return [
            'page' => is_array($pageSettings['page'] ?? null) ? (array) $pageSettings['page'] : [],
            'template' => is_array($pageSettings['template'] ?? null) ? (array) $pageSettings['template'] : [],
            'record' => is_array($pageSettings['record'] ?? null) ? (array) $pageSettings['record'] : [],
        ];
    }

    protected function normalizeRoute(string $route): string
    {
        $normalized = '/' . trim($route, '/');

        return $normalized === '//' ? '/' : $normalized;
    }
}
