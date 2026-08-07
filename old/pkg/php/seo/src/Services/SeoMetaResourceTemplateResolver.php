<?php

namespace Init\Seo\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Init\Seo\Data\SeoResourceTemplateScope;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Seo\Support\SeoResourceTemplateScopeRegistry;

class SeoMetaResourceTemplateResolver
{
    public function findDefaultForResource(Model|string|null $resource, mixed $scopes = []): ?SeoMetaResourceTemplate
    {
        $resourceType = $resource instanceof Model ? $resource::class : $resource;

        if (! is_string($resourceType) || $resourceType === '') {
            return null;
        }

        $normalizedScopes = $resource instanceof Model
            ? [
                ...$this->scopesForResource($resource),
                ...$this->normalizeScopes($scopes),
            ]
            : $this->normalizeScopes($scopes);

        foreach ($normalizedScopes as $scope) {
            $template = SeoMetaResourceTemplate::query()
                ->where('resource_type', $resourceType)
                ->where('scope_key', $scope->key)
                ->where('scope_value', $scope->value)
                ->orderByDesc('is_default')
                ->orderBy('created_at')
                ->with('globalTemplate')
                ->first();

            if ($template instanceof SeoMetaResourceTemplate) {
                return $template;
            }
        }

        return SeoMetaResourceTemplate::query()
            ->where('resource_type', $resourceType)
            ->whereNull('scope_key')
            ->whereNull('scope_value')
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->with('globalTemplate')
            ->first();
    }

    /**
     * @return array<string, string>
     */
    public function optionsForResourceType(?string $resourceType, mixed $scopes = []): array
    {
        if (! is_string($resourceType) || $resourceType === '') {
            return [];
        }

        return $this->queryAvailableTemplates($resourceType, $scopes)
            ->orderByRaw('CASE WHEN scope_key IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scope_key')
            ->orderBy('scope_value')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (SeoMetaResourceTemplate $template): array => [
                (string) $template->getKey() => $this->makeLabel($template),
            ])
            ->all();
    }

    public function defaultTemplateIdForResourceType(?string $resourceType, mixed $scopes = []): ?string
    {
        return $this->findDefaultForResource($resourceType, $scopes)?->getKey();
    }

    /**
     * @return array<int, SeoResourceTemplateScope>
     */
    public function scopesForResource(?Model $resource): array
    {
        return SeoResourceTemplateScopeRegistry::resolve($resource);
    }

    public function signatureForResource(Model|string|null $resource, mixed $scopes = []): string
    {
        $resourceType = $resource instanceof Model ? $resource::class : $resource;
        $normalizedScopes = $resource instanceof Model
            ? [
                ...$this->scopesForResource($resource),
                ...$this->normalizeScopes($scopes),
            ]
            : $this->normalizeScopes($scopes);

        return $this->signatureFor($resourceType, $normalizedScopes);
    }

    public function signatureFor(?string $resourceType, mixed $scopes = []): string
    {
        $parts = [$resourceType ?? ''];

        foreach ($this->normalizeScopes($scopes) as $scope) {
            $parts[] = $scope->key . '=' . $scope->value;
        }

        return implode('|', $parts);
    }

    /**
     * @return array<int, SeoResourceTemplateScope>
     */
    public function normalizeScopes(mixed $scopes): array
    {
        $normalized = SeoResourceTemplateScopeRegistry::normalize($scopes);
        $unique = [];

        foreach ($normalized as $scope) {
            $unique[$scope->key . ':' . $scope->value] = $scope;
        }

        return array_values($unique);
    }

    protected function queryAvailableTemplates(string $resourceType, mixed $scopes = []): Builder
    {
        $normalizedScopes = $this->normalizeScopes($scopes);

        return SeoMetaResourceTemplate::query()
            ->where('resource_type', $resourceType)
            ->where(function (Builder $query) use ($normalizedScopes): void {
                $query->where(function (Builder $generic): void {
                    $generic
                        ->whereNull('scope_key')
                        ->whereNull('scope_value');
                });

                foreach ($normalizedScopes as $scope) {
                    $query->orWhere(function (Builder $scoped) use ($scope): void {
                        $scoped
                            ->where('scope_key', $scope->key)
                            ->where('scope_value', $scope->value);
                    });
                }
            });
    }

    protected function makeLabel(SeoMetaResourceTemplate $template): string
    {
        $label = (string) ($template->name ?: $template->code ?: $template->resource_type);

        if (filled($template->scope_key) && filled($template->scope_value)) {
            $label .= sprintf(' [%s=%s]', $template->scope_key, $template->scope_value);
        }

        if ($template->is_default) {
            $label .= ' • default';
        }

        return $label;
    }
}
