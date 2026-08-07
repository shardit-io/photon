<?php

namespace Init\PublicationAi\Support;

use Illuminate\Support\Collection;

class PublicationAiLocaleOptions
{
    /**
     * @return Collection<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>
     */
    public function editableDefinitions(): Collection
    {
        $definitions = $this->definitionsFromSettingsRegistry('editable')
            ?? $this->definitionsFromPublicationHelper('editable')
            ?? $this->definitionsFromConfig();

        return $definitions
            ->filter(fn (array $definition): bool => $definition['status'] !== 'inactive')
            ->sortBy([
                ['sort_order', 'asc'],
                ['label', 'asc'],
            ])
            ->values();
    }

    /**
     * @return array<string, string>
     */
    public function editableOptions(): array
    {
        return $this->editableDefinitions()
            ->mapWithKeys(fn (array $definition): array => [
                $definition['code'] => $this->formatLabel($definition),
            ])
            ->all();
    }

    public function defaultLocale(): string
    {
        $definitions = $this->editableDefinitions();
        $default = $definitions->firstWhere('is_default', true);

        if (is_array($default)) {
            return $default['code'];
        }

        return (string) ($definitions->first()['code'] ?? config('publication-ai.defaults.locale', 'ru'));
    }

    /**
     * @return array<int, string>
     */
    public function editableCodes(): array
    {
        return $this->editableDefinitions()
            ->pluck('code')
            ->values()
            ->all();
    }

    protected function formatLabel(array $definition): string
    {
        if ($definition['status'] === 'draft') {
            return sprintf('%s · draft', $definition['label']);
        }

        return $definition['label'];
    }

    /**
     * @return Collection<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>|null
     */
    protected function definitionsFromSettingsRegistry(string $projection): ?Collection
    {
        $class = 'Init\\Settings\\Support\\LocaleRegistry';

        if (! class_exists($class)) {
            return null;
        }

        $registry = app($class);

        if (! method_exists($registry, $projection)) {
            return null;
        }

        return $this->normalizeDefinitions($registry->{$projection}());
    }

    /**
     * @return Collection<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>|null
     */
    protected function definitionsFromPublicationHelper(string $projection): ?Collection
    {
        $class = 'Init\\Publication\\Support\\TranslatableLocales';

        if (! class_exists($class) || ! method_exists($class, $projection)) {
            return null;
        }

        return $this->normalizeDefinitions($class::{$projection}());
    }

    /**
     * @return Collection<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>
     */
    protected function definitionsFromConfig(): Collection
    {
        $configured = config('translatable.locales', []);
        $defaultLocale = (string) config('publication-ai.defaults.locale', 'ru');

        return $this->normalizeDefinitions($configured)
            ->map(function (array $definition) use ($defaultLocale): array {
                if ($definition['code'] === $defaultLocale) {
                    $definition['is_default'] = true;
                }

                return $definition;
            });
    }

    /**
     * @param mixed $source
     * @return Collection<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>
     */
    protected function normalizeDefinitions(mixed $source): Collection
    {
        $items = collect(is_array($source) ? $source : ($source instanceof Collection ? $source->all() : (array) $source));

        return $items
            ->map(function (mixed $item, mixed $key): ?array {
                if (is_string($key) && is_string($item)) {
                    return $this->makeDefinition($key, label: $item);
                }

                if (is_string($item)) {
                    return $this->makeDefinition($item, label: $this->fallbackLabel($item));
                }

                if (is_array($item)) {
                    if (isset($item['code'])) {
                        return $this->makeDefinition(
                            (string) $item['code'],
                            label: (string) ($item['label'] ?? $item['name'] ?? $this->fallbackLabel((string) $item['code'])),
                            status: (string) ($item['status'] ?? 'active'),
                            isDefault: (bool) ($item['is_default'] ?? $item['isDefault'] ?? false),
                            sortOrder: (int) ($item['sort_order'] ?? $item['sortOrder'] ?? 0),
                        );
                    }

                    if (is_string($key) && is_string($item['label'] ?? null)) {
                        return $this->makeDefinition($key, label: (string) $item['label']);
                    }
                }

                if (is_object($item)) {
                    $code = $item->code ?? (method_exists($item, 'code') ? $item->code() : null);

                    if (is_string($code) && $code !== '') {
                        $label = $item->label ?? $item->name ?? (method_exists($item, 'label') ? $item->label() : $this->fallbackLabel($code));
                        $status = $item->status ?? (method_exists($item, 'status') ? $item->status() : 'active');
                        $isDefault = $item->is_default ?? $item->isDefault ?? (method_exists($item, 'isDefault') ? $item->isDefault() : false);
                        $sortOrder = $item->sort_order ?? $item->sortOrder ?? (method_exists($item, 'sortOrder') ? $item->sortOrder() : 0);

                        return $this->makeDefinition(
                            $code,
                            label: (string) $label,
                            status: is_object($status) && method_exists($status, 'value') ? (string) $status->value : (string) $status,
                            isDefault: (bool) $isDefault,
                            sortOrder: (int) $sortOrder,
                        );
                    }
                }
                return null;
            })
            ->filter()
            ->values();
    }

    /**
     * @return array{code: string, label: string, status: string, is_default: bool, sort_order: int}
     */
    protected function makeDefinition(
        string $code,
        string $label,
        string $status = 'active',
        bool $isDefault = false,
        int $sortOrder = 0,
    ): array {
        return [
            'code' => trim($code),
            'label' => trim($label) !== '' ? trim($label) : $this->fallbackLabel($code),
            'status' => trim($status) !== '' ? trim($status) : 'active',
            'is_default' => $isDefault,
            'sort_order' => $sortOrder,
        ];
    }

    protected function fallbackLabel(string $code): string
    {
        return match ($code) {
            'ru' => 'Русский',
            'en' => 'English',
            'kk' => 'Қазақша',
            default => strtoupper($code),
        };
    }
}
