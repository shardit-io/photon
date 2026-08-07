<?php

namespace Init\Seo\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Models\SeoMetaGlobalTemplate;

class SeoMetaCollectionService
{
    public function __construct(
        private readonly SeoMetaService $seoMetaService,
        private readonly SeoMetaResourceTemplateResolver $resourceTemplateResolver,
    ) {
    }

    /**
     * @param iterable<Model> $entities
     * @return array<string, \Init\Seo\Data\SeoMetaData>
     */
    public function getForEntities(iterable $entities, string $seoRelation = 'seoMeta'): array
    {
        $collection = collect($entities)->filter(fn (mixed $item): bool => $item instanceof Model);

        if ($collection->isEmpty()) {
            return [];
        }

        $defaults = ['global' => $this->getDefaultGlobalTemplate(), 'resource' => []];

        $result = [];

        $collection
            ->groupBy(fn (Model $model): string => $model::class)
            ->each(function (Collection $models, string $class) use (&$result, &$defaults, $seoRelation): void {
                $eloquentCollection = new \Illuminate\Database\Eloquent\Collection($models->all());
                $eloquentCollection->loadMissing($seoRelation);

                $ids = $eloquentCollection->map->getKey();

                $seoMetas = SeoMeta::query()
                    ->where('seoable_type', $class)
                    ->whereIn('seoable_id', $ids)
                    ->with(['resourceTemplate.globalTemplate'])
                    ->get()
                    ->keyBy('seoable_id');

                foreach ($eloquentCollection as $model) {
                    $seoMeta = $model->relationLoaded($seoRelation)
                        ? $model->getRelationValue($seoRelation)
                        : null;

                    if (! $seoMeta instanceof SeoMeta) {
                        $seoMeta = $seoMetas->get($model->getKey());
                    }

                    $resourceCacheKey = $this->resourceTemplateResolver->signatureForResource($model);
                    $defaults['resource'][$resourceCacheKey] ??= $this->resourceTemplateResolver->findDefaultForResource($model);

                    $resourceTemplate = $seoMeta?->resourceTemplate ?? $defaults['resource'][$resourceCacheKey];
                    $globalTemplate = $resourceTemplate?->globalTemplate ?? $defaults['global'];

                    $result[$model->getKey()] = $this->seoMetaService->buildSeoData(
                        $seoMeta,
                        $resourceTemplate,
                        $globalTemplate,
                        $model,
                    );
                }
            });

        return $result;
    }

    private function getDefaultGlobalTemplate(): ?SeoMetaGlobalTemplate
    {
        return SeoMetaGlobalTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->first();
    }
}
