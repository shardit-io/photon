<?php

namespace Init\Publication\Support;

use Illuminate\Support\Str;
use Init\Taxonomy\Models\Taxonomy;

class PublicationEntityRegistry
{
    /**
     * @return array<string, array<string, string>>
     */
    public static function all(): array
    {
        $configured = config('publication.entities', []);

        if (! is_array($configured) || $configured === []) {
            $configured = ['blog' => []];
        }

        $entities = [];

        foreach ($configured as $code => $entity) {
            if (! is_string($code) || $code === '') {
                continue;
            }

            $entities[$code] = static::normalize($code, is_array($entity) ? $entity : []);
        }

        return $entities;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (static::all() as $code => $entity) {
            $options[$code] = $entity['label'];
        }

        return $options;
    }

    public static function default(): string
    {
        return array_key_first(static::all()) ?? 'blog';
    }

    /**
     * @return array<string, string>
     */
    public static function entity(string $code): array
    {
        return static::all()[$code] ?? static::normalize($code, []);
    }

    public static function hasEntity(string $code): bool
    {
        return array_key_exists($code, static::all());
    }

    public static function label(string $code): string
    {
        return static::entity($code)['label'];
    }

    public static function commentsEnabled(string $code): bool
    {
        return filter_var(static::entity($code)['comments_enabled'] ?? true, FILTER_VALIDATE_BOOL);
    }

    public static function reactionActorMode(string $code): string
    {
        return (string) (static::entity($code)['reaction_actor_mode'] ?? 'auth');
    }

    public static function categoryTaxonomyId(string $entityCode): ?string
    {
        return Taxonomy::query()
            ->where('code', static::entity($entityCode)['category_taxonomy_code'])
            ->value('id');
    }

    public static function tagTaxonomyId(string $entityCode): ?string
    {
        return Taxonomy::query()
            ->where('code', static::entity($entityCode)['tag_taxonomy_code'])
            ->value('id');
    }

    /**
     * @return array<int, string>
     */
    public static function categoryTaxonomyCodes(): array
    {
        return array_values(array_map(
            fn (array $entity): string => $entity['category_taxonomy_code'],
            static::all()
        ));
    }

    /**
     * @return array<int, string>
     */
    public static function tagTaxonomyCodes(): array
    {
        return array_values(array_map(
            fn (array $entity): string => $entity['tag_taxonomy_code'],
            static::all()
        ));
    }

    public static function findEntityCodeByTaxonomy(?string $taxonomyCode): ?string
    {
        if (! filled($taxonomyCode)) {
            return null;
        }

        foreach (static::all() as $code => $entity) {
            if (
                $entity['category_taxonomy_code'] === $taxonomyCode
                || $entity['tag_taxonomy_code'] === $taxonomyCode
            ) {
                return $code;
            }
        }

        return null;
    }

    public static function labelByTaxonomyCode(?string $taxonomyCode): string
    {
        $entityCode = static::findEntityCodeByTaxonomy($taxonomyCode);

        return $entityCode ? static::label($entityCode) : 'Неизвестно';
    }

    /**
     * @param array<string, mixed> $entity
     * @return array<string, string>
     */
    protected static function normalize(string $code, array $entity): array
    {
        $safeCode = Str::of($code)
            ->replaceMatches('/[^A-Za-z0-9]+/', '_')
            ->snake()
            ->trim('_')
            ->value();

        $label = static::localizedString($entity['label'] ?? null, Str::headline($code));

        return [
            'label' => $label,
            'singular_label' => static::localizedString($entity['singular_label'] ?? null, 'Публикация'),
            'plural_label' => static::localizedString($entity['plural_label'] ?? null, $label),
            'category_taxonomy_code' => (string) ($entity['category_taxonomy_code'] ?? 'publication_' . $safeCode . '_categories'),
            'category_taxonomy_name' => static::localizedString(
                $entity['category_taxonomy_name'] ?? null,
                'Категории: ' . $label,
            ),
            'tag_taxonomy_code' => (string) ($entity['tag_taxonomy_code'] ?? 'publication_' . $safeCode . '_tags'),
            'tag_taxonomy_name' => static::localizedString(
                $entity['tag_taxonomy_name'] ?? null,
                'Теги: ' . $label,
            ),
            'comments_enabled' => filter_var($entity['comments_enabled'] ?? true, FILTER_VALIDATE_BOOL) ? '1' : '0',
            'reaction_actor_mode' => (string) ($entity['reaction_actor_mode'] ?? 'auth'),
        ];
    }

    /**
     * @param mixed $value
     */
    protected static function localizedString(mixed $value, string $fallback): string
    {
        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        if (! is_array($value)) {
            return $fallback;
        }

        $locale = static::normalizedLocale((string) app()->getLocale());
        $fallbackLocale = static::normalizedLocale((string) config('app.fallback_locale', 'en'));

        foreach ([$locale, $fallbackLocale, 'en', 'ru'] as $candidate) {
            if (
                $candidate !== ''
                && is_string($value[$candidate] ?? null)
                && trim((string) $value[$candidate]) !== ''
            ) {
                return (string) $value[$candidate];
            }
        }

        foreach ($value as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return $candidate;
            }
        }

        return $fallback;
    }

    protected static function normalizedLocale(string $locale): string
    {
        return Str::of($locale)
            ->trim()
            ->lower()
            ->replace('_', '-')
            ->before('-')
            ->value();
    }
}
