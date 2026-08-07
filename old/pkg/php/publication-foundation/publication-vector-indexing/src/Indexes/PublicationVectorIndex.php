<?php

namespace Init\PublicationVectorIndexing\Indexes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Init\Publication\Models\Publication;
use Init\Publication\Models\PublicationTranslation;
use Init\Publication\Support\RichContentTextExtractor;
use Init\PublicationVectorIndexing\Support\PublicationVectorIndexingConfig;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Indexes\AbstractEloquentVectorIndex;

class PublicationVectorIndex extends AbstractEloquentVectorIndex
{
    public const KEY = 'publications';

    public function __construct(
        EnqueueVectorIndexSyncAction $enqueueSync,
        private readonly PublicationVectorIndexingConfig $config,
    ) {
        parent::__construct($enqueueSync);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function collection(): string
    {
        return $this->config->publicationsCollection();
    }

    /**
     * @return array<int, PayloadFieldIndex>
     */
    public function payloadIndexes(): array
    {
        return [
            PayloadFieldIndex::new('entity_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('entity_code', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('status', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('slug', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('published_at', PayloadFieldIndexSchema::DATETIME),
        ];
    }

    protected function modelClass(): string
    {
        return Publication::class;
    }

    /**
     * @param array<int, string> $ids
     */
    protected function documentQuery(array $ids): Builder
    {
        return parent::documentQuery($ids)
            ->publiclyVisible()
            ->withTranslation()
            ->with('translations');
    }

    /**
     * @param array<int, string> $ids
     */
    protected function hydrateQuery(array $ids): Builder
    {
        return parent::hydrateQuery($ids)
            ->publiclyVisible()
            ->withTranslation()
            ->with('translations');
    }

    protected function buildText(Model $model): string
    {
        /** @var Publication $model */
        $parts = array_values(array_filter([
            'publication',
            $model->entity_code,
            ...$this->translationTextParts($model),
        ], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        return implode("\n", $parts);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(Model $model): array
    {
        /** @var Publication $model */
        return [
            'entity_type' => 'publication',
            'entity_id' => (string) $model->getKey(),
            'entity_code' => $model->entity_code,
            'status' => $model->status instanceof \BackedEnum ? $model->status->value : (string) $model->status,
            'slug' => $model->slug,
            'title' => $model->title,
            'titles' => $model->translations
                ->mapWithKeys(static fn (PublicationTranslation $translation): array => [$translation->locale => $translation->title])
                ->all(),
            'published_at' => $model->published_at?->toAtomString(),
            'meta' => array_filter([
                'entity_code' => $model->entity_code,
                'published_at' => $model->published_at?->toAtomString(),
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function translationTextParts(Publication $publication): array
    {
        return $publication->translations
            ->sortBy('locale')
            ->flatMap(function (PublicationTranslation $translation): array {
                return array_values(array_filter([
                    $translation->locale,
                    $translation->title,
                    $this->clipText($translation->excerpt, $this->config->excerptClip()),
                    $this->clipText(
                        RichContentTextExtractor::extract($translation->content),
                        $this->config->contentClip(),
                    ),
                ], static fn (mixed $value): bool => is_string($value) && $value !== ''));
            })
            ->values()
            ->all();
    }

    private function clipText(?string $value, int $limit): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value));

        if ($value === null || $value === '') {
            return '';
        }

        if ($limit <= 0) {
            return '';
        }

        return Str::limit($value, $limit, '');
    }
}
