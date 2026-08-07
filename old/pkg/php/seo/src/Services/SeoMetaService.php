<?php

namespace Init\Seo\Services;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Init\Seo\Contracts\SeoableMedia;
use Init\Seo\Contracts\WithSeoExtraFields;
use Init\Seo\Data\SeoExtraFields;
use Init\Seo\Data\SeoMetaData;
use Init\Seo\Enums\SeoArrayAction;
use Init\Seo\Enums\SeoMediaAction;
use Init\Seo\Enums\SeoMediaField;
use Init\Seo\Enums\SeoValueAction;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Seo\Support\NumberParser;
use Init\Seo\Support\SeoFieldConfig;
use InvalidArgumentException;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class SeoMetaService
{
    private Environment $twig;

    public function __construct(
        private readonly SeoMetaResourceTemplateResolver $resourceTemplateResolver,
        ?Environment $twig = null,
    ) {
        $this->twig = $twig ?? new Environment(new ArrayLoader(), [
            'autoescape' => false,
            'strict_variables' => false,
        ]);
    }

    public function getData(string $id): SeoMetaData
    {
        $seoMeta = SeoMeta::query()
            ->with(['seoable', 'resourceTemplate.globalTemplate'])
            ->findOrFail($id);

        $resource = $seoMeta->seoable;
        $resourceTemplate = $this->resolveResourceTemplate($seoMeta, $resource);
        $globalTemplate = $this->resolveGlobalTemplate($resourceTemplate, $resource);

        return $this->buildSeoMetaData($seoMeta, $resourceTemplate, $globalTemplate, $resource);
    }

    public function getEntitySeoData(Model $entity, string $seoRelation = 'seoMeta'): ?SeoMetaData
    {
        $seoMeta = $this->resolveSeoMetaRelation($entity, $seoRelation);

        if ($seoMeta instanceof SeoMeta) {
            $resourceTemplate = $this->resolveResourceTemplate($seoMeta, $entity);
            $globalTemplate = $this->resolveGlobalTemplate($resourceTemplate, $entity);

            return $this->buildSeoMetaData($seoMeta, $resourceTemplate, $globalTemplate, $entity);
        }

        $resourceTemplate = $this->resourceTemplateResolver->findDefaultForResource($entity);
        $globalTemplate = $this->resolveGlobalTemplate($resourceTemplate, $entity);

        if (! $resourceTemplate && ! $globalTemplate) {
            return null;
        }

        return $this->buildSeoMetaData(null, $resourceTemplate, $globalTemplate, $entity);
    }

    /**
     * @param iterable<Model> $entities
     * @return array<string, SeoMetaData>
     */
    public function getEntitiesSeoData(iterable $entities, string $seoRelation = 'seoMeta'): array
    {
        return app(SeoMetaCollectionService::class, ['seoMetaService' => $this])
            ->getForEntities($entities, $seoRelation);
    }

    public function buildSeoData(
        ?SeoMeta $seoMeta,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
        ?Model $resource,
    ): SeoMetaData {
        return $this->buildSeoMetaData($seoMeta, $resourceTemplate, $globalTemplate, $resource);
    }

    private function buildSeoMetaData(
        ?SeoMeta $seoMeta,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
        ?Model $resource,
    ): SeoMetaData {
        $context = $this->buildContext($seoMeta, $resource, $resourceTemplate, $globalTemplate);

        $values = [];
        foreach (SeoFieldConfig::valueFields() as $field) {
            $values[$field] = $this->cascadeValueField(
                $field,
                $seoMeta,
                $resourceTemplate,
                $globalTemplate,
                $context,
            );
        }

        $descriptionMaxLength = $this->resolveDescriptionMaxLength(
            $seoMeta,
            $resourceTemplate,
            $globalTemplate,
            $context,
        );

        if (isset($values['description'])) {
            $values['description'] = $this->truncateDescription(
                $values['description'],
                $descriptionMaxLength,
            );
        }

        $arrays = [];
        foreach (SeoFieldConfig::arrayFields() as $field) {
            $arrays[$field] = $this->cascadeArrayField(
                $field,
                $seoMeta,
                $resourceTemplate,
                $globalTemplate,
                $context,
            );
        }

        $media = [];
        foreach (SeoFieldConfig::mediaFields() as $field) {
            $media[$field->value] = $this->resolveMediaField(
                $field,
                $seoMeta,
                $resourceTemplate,
                $globalTemplate,
                $resource,
            );
        }

        $priority = $this->normalizePriority($values['priority'] ?? null, $context);

        return new SeoMetaData(
            title: $values['title'] ?? null,
            description: $values['description'] ?? null,
            keywords: $arrays['keywords'] ?? [],
            canonicalUrl: $values['canonical_url'] ?? null,
            robots: $values['robots'] ?? null,
            ogTitle: $values['og_title'] ?? null,
            ogDescription: $values['og_description'] ?? null,
            ogType: $values['og_type'] ?? null,
            ogUrl: $values['og_url'] ?? null,
            twitterTitle: $values['twitter_title'] ?? null,
            twitterDescription: $values['twitter_description'] ?? null,
            jsonLd: $arrays['json_ld'] ?? [],
            ogImage: $media['og_image'] ?? null,
            twitterImage: $media['twitter_image'] ?? null,
            priority: $priority,
        );
    }

    private function cascadeValueField(
        string $field,
        ?SeoMeta $seoMeta,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
        array $context,
    ): ?string {
        [$value, $stop] = $this->renderValue(
            $seoMeta?->getAttribute($field),
            $seoMeta?->getAttribute("{$field}_action"),
            $context,
            null,
        );

        if ($stop) {
            return $value;
        }

        [$value, $stop] = $this->renderValue(
            $resourceTemplate?->getAttribute($field),
            $resourceTemplate?->getAttribute("{$field}_action"),
            $context,
            $value,
        );

        if ($stop) {
            return $value;
        }

        [$value] = $this->renderValue(
            $globalTemplate?->getAttribute($field),
            SeoValueAction::Embedded,
            $context,
            $value,
        );

        return $value;
    }

    private function cascadeArrayField(
        string $field,
        ?SeoMeta $seoMeta,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
        array $context,
    ): array {
        $result = $this->renderArrayTemplates(
            $this->castToArray($globalTemplate?->getAttribute($field)),
            $context,
        );

        $result = $this->applyArrayAction(
            $result,
            $this->renderArrayTemplates($resourceTemplate?->getAttribute($field) ?? [], $context),
            $resourceTemplate?->getAttribute("{$field}_action"),
        );

        $result = $this->applyArrayAction(
            $result,
            $this->renderArrayTemplates($seoMeta?->getAttribute($field) ?? [], $context),
            $seoMeta?->getAttribute("{$field}_action"),
        );

        return $result;
    }

    private function resolveMediaField(
        SeoMediaField $field,
        ?SeoMeta $seoMeta,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
        ?object $resource,
    ): ?Media {
        $action = $seoMeta
            ? $this->normalizeMediaAction($seoMeta->getAttribute($field->actionColumn()))
            : SeoMediaAction::ResourceOrEmbedded;

        $collectionName = $field->collection()->value;
        $seoMedia = $seoMeta?->getFirstMedia($collectionName);

        return match ($action) {
            SeoMediaAction::Force => $seoMedia,
            SeoMediaAction::Resource => $this->resolveResourceMedia($field, $resource),
            SeoMediaAction::ResourceOrEmbedded => $seoMedia
                ?? $this->resolveResourceMedia($field, $resource)
                ?? $resourceTemplate?->getFirstMedia($collectionName)
                ?? $globalTemplate?->getFirstMedia($collectionName),
        };
    }

    private function resolveResourceMedia(SeoMediaField $field, ?object $resource): ?Media
    {
        if (! $resource instanceof SeoableMedia) {
            return null;
        }

        $accessor = $field->resourceAccessor();

        if (! method_exists($resource, $accessor)) {
            throw new InvalidArgumentException(sprintf(
                '%s must implement %s::%s to provide SEO media.',
                $resource::class,
                SeoableMedia::class,
                $accessor,
            ));
        }

        return $resource->{$accessor}();
    }

    private function normalizeMediaAction(SeoMediaAction|string|null $action): SeoMediaAction
    {
        if ($action instanceof SeoMediaAction) {
            return $action;
        }

        if (is_string($action)) {
            return SeoMediaAction::from($action);
        }

        return SeoMediaAction::ResourceOrEmbedded;
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private function renderValue(
        ?string $template,
        SeoValueAction|string|null $action,
        array $context,
        mixed $embeddedValue,
    ): array {
        $effectiveAction = $this->normalizeValueAction($action);

        if ($template === null) {
            if ($effectiveAction === SeoValueAction::Force) {
                return [null, true];
            }

            return [$embeddedValue, false];
        }

        $renderContext = $context;
        $renderContext['EMBEDDED'] = $embeddedValue;
        $renderContext['embedded'] = $embeddedValue;

        $value = $this->renderTemplate($template, $renderContext);

        return [$value, $effectiveAction === SeoValueAction::Force];
    }

    private function normalizeValueAction(SeoValueAction|string|null $action): SeoValueAction
    {
        if ($action instanceof SeoValueAction) {
            return $action;
        }

        if (is_string($action)) {
            return SeoValueAction::from($action);
        }

        return SeoValueAction::Embedded;
    }

    private function renderTemplate(string $template, array $context): string
    {
        try {
            return $this->twig->createTemplate($template)->render($context);
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                sprintf('Unable to render SEO template: %s', $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    private function castToArray(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_array($value)) {
            return $value;
        }

        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        return is_array($value) ? $value : [];
    }

    private function applyArrayAction(array $base, mixed $incoming, SeoArrayAction|string|null $action): array
    {
        $incomingArray = $this->castToArray($incoming);
        $effectiveAction = $this->normalizeArrayAction($action);

        if ($incomingArray === []) {
            if ($effectiveAction === SeoArrayAction::Replace) {
                return [];
            }

            return $base;
        }

        if ($effectiveAction === SeoArrayAction::Replace) {
            return $incomingArray;
        }

        if ($this->isAssoc($base) || $this->isAssoc($incomingArray)) {
            return array_replace_recursive($base, $incomingArray);
        }

        return array_values(array_unique(array_merge($base, $incomingArray)));
    }

    private function normalizeArrayAction(SeoArrayAction|string|null $action): SeoArrayAction
    {
        if ($action instanceof SeoArrayAction) {
            return $action;
        }

        if (is_string($action)) {
            return SeoArrayAction::from($action);
        }

        return SeoArrayAction::Add;
    }

    private function normalizePriority(mixed $raw, array $context): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $rendered = is_string($raw) ? $this->renderTemplate($raw, $context) : (string) $raw;
        $parsed = NumberParser::parse($rendered);

        if ($parsed === null) {
            $this->seoErrorLog()->error('Unable to parse SEO priority', [
                'raw' => $raw,
                'rendered' => $rendered,
            ]);
        }

        return $parsed;
    }

    private function seoErrorLog(): \Psr\Log\LoggerInterface
    {
        return Log::build([
            'driver' => 'single',
            'path' => config('seo.errors_log_path'),
            'level' => 'error',
        ]);
    }

    private function renderArrayTemplates(array $values, array $context): array
    {
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $values[$key] = $this->renderTemplate($value, $context);
                continue;
            }

            if (is_array($value)) {
                $values[$key] = $this->renderArrayTemplates($value, $context);
            }
        }

        return $values;
    }

    private function isAssoc(array $array): bool
    {
        return $array !== [] && array_keys($array) !== range(0, count($array) - 1);
    }

    private function resolveResourceTemplate(?SeoMeta $seoMeta, ?Model $resource): ?SeoMetaResourceTemplate
    {
        if ($seoMeta?->relationLoaded('resourceTemplate')) {
            $template = $seoMeta->getRelation('resourceTemplate');
            if ($template instanceof SeoMetaResourceTemplate) {
                return $template;
            }
        }

        if ($seoMeta?->resourceTemplate) {
            return $seoMeta->resourceTemplate;
        }

        if ($resource) {
            return $this->resourceTemplateResolver->findDefaultForResource($resource);
        }

        return null;
    }

    private function resolveGlobalTemplate(
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?Model $resource,
    ): ?SeoMetaGlobalTemplate {
        if ($resourceTemplate?->relationLoaded('globalTemplate')) {
            return $resourceTemplate->globalTemplate;
        }

        if ($resourceTemplate?->globalTemplate) {
            return $resourceTemplate->globalTemplate;
        }

        if ($resource instanceof Model && method_exists($resource, 'seoMetaGlobalTemplate')) {
            $global = $resource->seoMetaGlobalTemplate;
            if ($global instanceof SeoMetaGlobalTemplate) {
                return $global;
            }
        }

        return SeoMetaGlobalTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->first();
    }

    public function resolveSeoMetaRelation(Model $entity, string $relation): ?SeoMeta
    {
        if ($entity->relationLoaded($relation)) {
            $related = $entity->getRelationValue($relation);
        } elseif (method_exists($entity, $relation)) {
            $related = $entity->{$relation}()->first();
        } else {
            return null;
        }

        return $related instanceof SeoMeta ? $related : null;
    }

    private function buildContext(
        ?SeoMeta $seoMeta,
        ?object $resource,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
    ): array {
        $resourceData = $this->modelToArray($resource);
        $extraFields = $this->extractSeoExtraFields($resource);

        return array_merge(
            $resourceData,
            [
                'resource' => $resourceData,
                'seo_meta' => $seoMeta?->toArray() ?? [],
                'resource_template' => $resourceTemplate?->toArray() ?? [],
                'global_template' => $globalTemplate?->toArray() ?? [],
                'seo_extra_fields' => $extraFields,
            ],
        );
    }

    private function modelToArray(?object $model): array
    {
        if ($model === null) {
            return [];
        }

        if ($model instanceof Arrayable) {
            $data = $model->toArray();
        } elseif ($model instanceof \JsonSerializable) {
            $data = $model->jsonSerialize();
        } else {
            $data = [];
        }

        return is_array($data) ? $data : [];
    }

    private function extractSeoExtraFields(?object $resource): array
    {
        if (! $resource instanceof WithSeoExtraFields) {
            return [];
        }

        $extraFields = $resource->getSeoExtraFields();

        if (! $extraFields instanceof SeoExtraFields) {
            return [];
        }

        return $extraFields->toKeyValue();
    }

    private function resolveDescriptionMaxLength(
        ?SeoMeta $seoMeta,
        ?SeoMetaResourceTemplate $resourceTemplate,
        ?SeoMetaGlobalTemplate $globalTemplate,
        array $context,
    ): ?int {
        $candidates = [
            $seoMeta?->description_max_length,
            $resourceTemplate?->description_max_length,
            $globalTemplate?->description_max_length,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }

            $rendered = is_string($candidate)
                ? $this->renderTemplate($candidate, $context)
                : (string) $candidate;

            $parsed = NumberParser::parse($rendered);

            if ($parsed !== null) {
                return (int) $parsed;
            }
        }

        return null;
    }

    private function truncateDescription(?string $description, ?int $maxLength): ?string
    {
        if ($description === null || $maxLength === null || $maxLength <= 0) {
            return $description;
        }

        if (mb_strlen($description) <= $maxLength) {
            return $description;
        }

        $slice = mb_substr($description, 0, $maxLength);
        $lastSpacePos = mb_strrpos($slice, ' ', 0, 'UTF-8');

        if ($lastSpacePos !== false) {
            $slice = mb_substr($slice, 0, $lastSpacePos);
        }

        return rtrim($slice);
    }
}
