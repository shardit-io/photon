<?php

namespace Init\Photon\Support;

final class PhotonLocalizedDocument
{
    private const MARKER = '__wbLocalizedValue';

    public function __construct(
        protected PhotonLocalizationManifest $manifest,
    ) {
    }

    /**
     * @param array<string, mixed> $documents
     * @return array<string, mixed>
     */
    public function mergeLocaleDocuments(array $documents, string $defaultLocale = 'en'): array
    {
        $canonical = [];
        $locales = array_keys($documents);

        usort($locales, static function (mixed $left, mixed $right) use ($defaultLocale): int {
            $leftValue = is_string($left) ? strtolower(trim($left)) : '';
            $rightValue = is_string($right) ? strtolower(trim($right)) : '';

            if ($leftValue === $defaultLocale && $rightValue !== $defaultLocale) {
                return -1;
            }

            if ($rightValue === $defaultLocale && $leftValue !== $defaultLocale) {
                return 1;
            }

            return strcmp($leftValue, $rightValue);
        });

        foreach ($locales as $locale) {
            $normalizedLocale = $this->normalizeLocale(is_string($locale) ? $locale : $defaultLocale);
            $document = $this->canonicalizeDocument($documents[$locale] ?? null, $defaultLocale);

            if (! is_array($document)) {
                continue;
            }

            if ($this->containsLocalizedMarkers($document)) {
                $document = $this->projectDocument($document, $normalizedLocale, $defaultLocale);
            }

            $canonical = $canonical === []
                ? $this->mergeDocumentForLocale([], $document, $normalizedLocale)
                : $this->mergeDocumentNode($canonical, $document, $normalizedLocale, preserveCanonicalStructure: true);
        }

        return $canonical;
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function mergeDocumentForLocale(array $document, array $localizedDocument, string $locale): array
    {
        return $this->mergeDocumentNode(
            $this->canonicalizeDocument($document) ?? [],
            $this->canonicalizeDocument($localizedDocument) ?? [],
            $this->normalizeLocale($locale),
            preserveCanonicalStructure: false,
        );
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function projectDocument(array $document, string $locale, string $defaultLocale = 'en'): array
    {
        $resolved = $this->projectNode(
            $document,
            $this->normalizeLocale($locale),
            $this->normalizeLocale($defaultLocale),
        );

        return is_array($resolved) ? $resolved : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function canonicalizeDocument(mixed $document, string $defaultLocale = 'en'): ?array
    {
        if (! is_array($document)) {
            return null;
        }

        if (! is_array($document['locales'] ?? null)) {
            return $document;
        }

        $merged = $this->mergeLocaleDocuments((array) $document['locales'], $defaultLocale);

        return $merged !== [] ? $merged : null;
    }

    public function isLocalizedValue(mixed $value): bool
    {
        return is_array($value)
            && ($value[self::MARKER] ?? false) === true
            && is_array($value['values'] ?? null);
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    protected function mergeDocumentNode(
        array $existing,
        array $incoming,
        string $locale,
        bool $preserveCanonicalStructure,
    ): array {
        $merged = $preserveCanonicalStructure ? $existing : $incoming;
        $merged['id'] = (string) ($incoming['id'] ?? $existing['id'] ?? '');
        $merged['route'] = (string) ($incoming['route'] ?? $existing['route'] ?? '/');
        $merged['updatedAt'] = (string) ($incoming['updatedAt'] ?? $existing['updatedAt'] ?? now()->toISOString());

        if (array_key_exists('routePattern', $incoming) || array_key_exists('routePattern', $existing)) {
            $merged['routePattern'] = (string) ($incoming['routePattern'] ?? $existing['routePattern'] ?? $merged['route']);
        }

        if (array_key_exists('name', $incoming) || array_key_exists('name', $existing)) {
            $merged['name'] = $this->mergeLocalizedLeaf($existing['name'] ?? null, $incoming['name'] ?? null, $locale, 'document.name');
        }

        $merged['blocks'] = $this->mergeBlocks(
            is_array($existing['blocks'] ?? null) ? $existing['blocks'] : [],
            is_array($incoming['blocks'] ?? null) ? $incoming['blocks'] : [],
            $locale,
            $preserveCanonicalStructure,
        );

        return $merged;
    }

    /**
     * @param list<mixed> $existingBlocks
     * @param list<mixed> $incomingBlocks
     * @return list<array<string, mixed>>
     */
    protected function mergeBlocks(
        array $existingBlocks,
        array $incomingBlocks,
        string $locale,
        bool $preserveCanonicalStructure,
    ): array {
        $existingById = [];

        foreach ($existingBlocks as $block) {
            if (! is_array($block) || ! isset($block['id']) || ! is_string($block['id'])) {
                continue;
            }

            $existingById[$block['id']] = $block;
        }

        $targetBlocks = $preserveCanonicalStructure ? $existingBlocks : $incomingBlocks;
        $merged = [];

        foreach ($targetBlocks as $index => $block) {
            if (! is_array($block)) {
                continue;
            }

            $incomingBlock = ! $preserveCanonicalStructure
                ? $block
                : (is_array($incomingBlocks[$index] ?? null) ? $incomingBlocks[$index] : null);
            $existingBlock = isset($block['id']) && is_string($block['id'])
                ? ($existingById[$block['id']] ?? [])
                : [];

            if ($preserveCanonicalStructure && ! is_array($incomingBlock)) {
                $merged[] = $existingBlock;
                continue;
            }

            $merged[] = $this->mergeBlockNode(
                is_array($existingBlock) ? $existingBlock : [],
                is_array($incomingBlock) ? $incomingBlock : $block,
                $locale,
                $preserveCanonicalStructure,
            );
        }

        return array_values(array_filter($merged, static fn (mixed $block): bool => is_array($block)));
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    protected function mergeBlockNode(
        array $existing,
        array $incoming,
        string $locale,
        bool $preserveCanonicalStructure,
    ): array {
        $module = (string) ($incoming['module'] ?? $existing['module'] ?? '');
        $type = (string) ($incoming['type'] ?? $existing['type'] ?? '');

        $merged = $preserveCanonicalStructure ? $existing : $incoming;
        $merged['id'] = (string) ($incoming['id'] ?? $existing['id'] ?? '');
        $merged['module'] = $module;
        $merged['type'] = $type;

        if (array_key_exists('bindings', $incoming) || array_key_exists('bindings', $existing)) {
            $merged['bindings'] = is_array($incoming['bindings'] ?? null)
                ? $incoming['bindings']
                : (is_array($existing['bindings'] ?? null) ? $existing['bindings'] : []);
        }

        if (array_key_exists('props', $incoming) || array_key_exists('props', $existing)) {
            $merged['props'] = $this->mergePropsNode(
                is_array($existing['props'] ?? null) ? $existing['props'] : [],
                is_array($incoming['props'] ?? null) ? $incoming['props'] : [],
                $locale,
                $module,
                $type,
                '',
                $preserveCanonicalStructure,
            );
        }

        if (array_key_exists('areas', $incoming) || array_key_exists('areas', $existing)) {
            $merged['areas'] = $this->mergeAreas(
                is_array($existing['areas'] ?? null) ? $existing['areas'] : [],
                is_array($incoming['areas'] ?? null) ? $incoming['areas'] : [],
                $locale,
                $preserveCanonicalStructure,
            );
        }

        return $merged;
    }

    /**
     * @param list<mixed> $existingAreas
     * @param list<mixed> $incomingAreas
     * @return list<array<string, mixed>>
     */
    protected function mergeAreas(
        array $existingAreas,
        array $incomingAreas,
        string $locale,
        bool $preserveCanonicalStructure,
    ): array {
        $existingById = [];

        foreach ($existingAreas as $area) {
            if (! is_array($area) || ! isset($area['id']) || ! is_string($area['id'])) {
                continue;
            }

            $existingById[$area['id']] = $area;
        }

        $targetAreas = $preserveCanonicalStructure ? $existingAreas : $incomingAreas;
        $merged = [];

        foreach ($targetAreas as $index => $area) {
            if (! is_array($area)) {
                continue;
            }

            $incomingArea = ! $preserveCanonicalStructure
                ? $area
                : (is_array($incomingAreas[$index] ?? null) ? $incomingAreas[$index] : null);
            $existingArea = isset($area['id']) && is_string($area['id'])
                ? ($existingById[$area['id']] ?? [])
                : [];

            if ($preserveCanonicalStructure && ! is_array($incomingArea)) {
                $merged[] = $existingArea;
                continue;
            }

            $merged[] = $this->mergeAreaNode(
                is_array($existingArea) ? $existingArea : [],
                is_array($incomingArea) ? $incomingArea : $area,
                $locale,
                $preserveCanonicalStructure,
            );
        }

        return array_values(array_filter($merged, static fn (mixed $area): bool => is_array($area)));
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    protected function mergeAreaNode(
        array $existing,
        array $incoming,
        string $locale,
        bool $preserveCanonicalStructure,
    ): array {
        $merged = $preserveCanonicalStructure ? $existing : $incoming;
        $merged['id'] = (string) ($incoming['id'] ?? $existing['id'] ?? '');

        if (array_key_exists('label', $incoming) || array_key_exists('label', $existing)) {
            $merged['label'] = (string) ($incoming['label'] ?? $existing['label'] ?? '');
        }

        $merged['blocks'] = $this->mergeBlocks(
            is_array($existing['blocks'] ?? null) ? $existing['blocks'] : [],
            is_array($incoming['blocks'] ?? null) ? $incoming['blocks'] : [],
            $locale,
            $preserveCanonicalStructure,
        );

        return $merged;
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    protected function mergePropsNode(
        array $existing,
        array $incoming,
        string $locale,
        string $module,
        string $type,
        string $path,
        bool $preserveCanonicalStructure,
    ): array {
        $keys = $preserveCanonicalStructure
            ? array_keys($existing)
            : array_keys($incoming);
        $merged = [];

        foreach ($keys as $key) {
            if (! is_string($key)) {
                continue;
            }

            if ($preserveCanonicalStructure && ! array_key_exists($key, $existing)) {
                continue;
            }

            if (! $preserveCanonicalStructure && ! array_key_exists($key, $incoming)) {
                continue;
            }

            $childPath = $path === '' ? $key : $path . '.' . $key;
            $merged[$key] = $this->mergePropValue(
                $existing[$key] ?? null,
                $incoming[$key] ?? null,
                $locale,
                $module,
                $type,
                $childPath,
                $preserveCanonicalStructure,
            );
        }

        return $merged;
    }

    protected function mergePropValue(
        mixed $existing,
        mixed $incoming,
        string $locale,
        string $module,
        string $type,
        string $path,
        bool $preserveCanonicalStructure,
    ): mixed {
        $mode = $this->manifest->modeFor($module, $type, $path);

        if ($mode === 'shared') {
            return $incoming;
        }

        if ($mode === 'localized') {
            return $this->mergeLocalizedLeaf($existing, $incoming, $locale, $path);
        }

        if (! is_array($incoming)) {
            throw new \RuntimeException(sprintf(
                'Photon localization schema is missing a rule for "%s::%s" prop path "%s".',
                $module,
                $type,
                $path,
            ));
        }

        if (array_is_list($incoming)) {
            $items = [];

            if ($preserveCanonicalStructure && is_array($existing) && array_is_list($existing)) {
                foreach ($existing as $index => $existingItem) {
                    if (! array_key_exists($index, $incoming)) {
                        $items[$index] = $existingItem;
                        continue;
                    }

                    $items[$index] = $this->mergePropValue(
                        $existingItem,
                        $incoming[$index],
                        $locale,
                        $module,
                        $type,
                        $path . '.*',
                        $preserveCanonicalStructure,
                    );
                }

                return array_values($items);
            }

            foreach ($incoming as $index => $item) {
                $items[$index] = $this->mergePropValue(
                    is_array($existing) && array_key_exists($index, $existing) ? $existing[$index] : null,
                    $item,
                    $locale,
                    $module,
                    $type,
                    $path . '.*',
                    $preserveCanonicalStructure,
                );
            }

            return array_values($items);
        }

        return $this->mergePropsNode(
            is_array($existing) ? $existing : [],
            $incoming,
            $locale,
            $module,
            $type,
            $path,
            $preserveCanonicalStructure,
        );
    }

    protected function mergeLocalizedLeaf(mixed $existing, mixed $incoming, string $locale, string $path): mixed
    {
        $values = [];

        if ($this->isLocalizedValue($existing)) {
            $values = is_array($existing['values'] ?? null) ? $existing['values'] : [];
        } elseif ($existing !== null) {
            $values[$this->defaultLocale()] = $existing;
        }

        $values[$locale] = $incoming;

        return [
            self::MARKER => true,
            'values' => $values,
        ];
    }

    private function projectNode(mixed $value, string $locale, string $defaultLocale): mixed
    {
        if ($this->isLocalizedValue($value)) {
            $values = $value['values'];

            return $values[$locale]
                ?? $values[$defaultLocale]
                ?? reset($values)
                ?? null;
        }

        if (! is_array($value)) {
            return $value;
        }

        $projected = [];

        foreach ($value as $key => $item) {
            $projected[$key] = $this->projectNode($item, $locale, $defaultLocale);
        }

        return $projected;
    }

    private function containsLocalizedMarkers(mixed $value): bool
    {
        if ($this->isLocalizedValue($value)) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if ($this->containsLocalizedMarkers($item)) {
                return true;
            }
        }

        return false;
    }

    protected function normalizeLocale(string $locale): string
    {
        $normalized = strtolower(trim($locale));

        return $normalized !== '' ? $normalized : 'en';
    }

    protected function defaultLocale(): string
    {
        return $this->normalizeLocale((string) config('app.fallback_locale', config('app.locale', 'en')));
    }
}
