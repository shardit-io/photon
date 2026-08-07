<?php

namespace Init\Seo\Support;

use Illuminate\Database\Eloquent\Model;
use Init\Seo\Data\SeoResourceTemplateScope;
use Traversable;

class SeoResourceTemplateScopeRegistry
{
    /**
     * @var array<string, array<int, callable(Model): mixed>>
     */
    protected static array $resolvers = [];

    public static function register(string $resourceType, callable $resolver): void
    {
        self::$resolvers[$resourceType] ??= [];
        self::$resolvers[$resourceType][] = $resolver;
    }

    /**
     * @return array<int, SeoResourceTemplateScope>
     */
    public static function resolve(?Model $resource): array
    {
        if (! $resource instanceof Model) {
            return [];
        }

        $scopes = [];

        foreach (self::$resolvers[$resource::class] ?? [] as $resolver) {
            foreach (self::normalize($resolver($resource)) as $scope) {
                $scopes[$scope->key . ':' . $scope->value] = $scope;
            }
        }

        return array_values($scopes);
    }

    /**
     * @return array<int, SeoResourceTemplateScope>
     */
    public static function normalize(mixed $resolved): array
    {
        if ($resolved instanceof SeoResourceTemplateScope) {
            return [$resolved];
        }

        if ($resolved instanceof Traversable) {
            $resolved = iterator_to_array($resolved);
        }

        if (! is_array($resolved) || $resolved === []) {
            return [];
        }

        if (array_is_list($resolved)) {
            $scopes = [];

            foreach ($resolved as $item) {
                foreach (self::normalize($item) as $scope) {
                    $scopes[] = $scope;
                }
            }

            return $scopes;
        }

        $scopes = [];

        foreach ($resolved as $key => $value) {
            if (! is_string($key) || $key === '' || blank($value)) {
                continue;
            }

            $scopes[] = new SeoResourceTemplateScope($key, (string) $value);
        }

        return $scopes;
    }
}
