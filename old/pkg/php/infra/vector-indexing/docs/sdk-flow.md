# SDK Flow

Ниже нормальный intended flow использования `init/vector-indexing`.

## Шаг 1. Создать доменный пакет поверх `init/vector-indexing`

Обычно это отдельный package, например:

- `init/locations-vector-indexing`
- `init/taxonomy-vector-indexing`
- `init/listing-vector-indexing`

Почему отдельный пакет, а не всё в core:

- semantic search не всегда нужен
- vector infra требует Qdrant, queue и embeddings provider
- доменный пакет может жить и без этого слоя

## Шаг 2. Зарегистрировать один или несколько индексов

Самый простой путь для Eloquent-моделей: наследоваться от `AbstractEloquentVectorIndex`.

Минимальный пример:

```php
<?php

namespace Init\ArticlesVectorIndexing\Indexes;

use Illuminate\Database\Eloquent\Model;
use Init\Articles\Models\Article;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Indexes\AbstractEloquentVectorIndex;

class ArticleVectorIndex extends AbstractEloquentVectorIndex
{
    public const KEY = 'articles';

    public function __construct(
        EnqueueVectorIndexSyncAction $enqueueSync,
    ) {
        parent::__construct($enqueueSync);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function collection(): string
    {
        return 'articles';
    }

    protected function modelClass(): string
    {
        return Article::class;
    }

    protected function buildText(Model $model): string
    {
        /** @var Article $model */
        return implode("\n", array_filter([
            'article',
            $model->title,
            $model->excerpt,
            $model->body,
        ]));
    }

    protected function buildPayload(Model $model): array
    {
        /** @var Article $model */
        return [
            'entity_id' => (string) $model->getKey(),
            'status' => $model->status,
            'author_id' => $model->author_id,
            'is_published' => (bool) $model->is_published,
        ];
    }
}
```

## Шаг 3. Зарегистрировать индекс в service provider

Пример:

```php
<?php

namespace Init\ArticlesVectorIndexing;

use Init\ArticlesVectorIndexing\Indexes\ArticleVectorIndex;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('articles-vector-indexing');
    }

    public function packageBooted(): void
    {
        $this->app
            ->make(VectorIndexRegistry::class)
            ->register($this->app->make(ArticleVectorIndex::class));
    }
}
```

## Шаг 4. Подключить invalidation

Сам пакет `vector-indexing` не знает, когда source model изменилась. Это ответственность доменного пакета.

Обычно есть два источника enqueue:

- `Eloquent observers`
- `scanner`

Observer-пример:

```php
<?php

namespace Init\ArticlesVectorIndexing\Observers;

use Illuminate\Support\Facades\DB;
use Init\Articles\Models\Article;
use Init\ArticlesVectorIndexing\Indexes\ArticleVectorIndex;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

class ArticleObserver
{
    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
    ) {}

    public function saved(Article $article): void
    {
        DB::afterCommit(function () use ($article): void {
            $this->enqueueSync->enqueue(
                ArticleVectorIndex::KEY,
                (string) $article->getKey(),
                VectorIndexSyncOperation::UPSERT,
            );
        });
    }

    public function deleted(Article $article): void
    {
        DB::afterCommit(function () use ($article): void {
            $this->enqueueSync->enqueue(
                ArticleVectorIndex::KEY,
                (string) $article->getKey(),
                VectorIndexSyncOperation::DELETE,
            );
        });
    }
}
```

## Шаг 5. Решить, достаточно ли стандартного scanner

`AbstractEloquentVectorIndex::scan()` уже умеет:

- находить новые записи
- находить записи, где `updated_at` новее последнего sync
- находить удаленные записи

По сути это догоняющий sync-механизм между source table и `vector_index_states`.

Он не пишет сразу в Qdrant. Он только находит рассинхрон и ставит нужные `UPSERT` / `DELETE` задачи
в `vector_index_syncs`, после чего их уже подхватывает обычный sync pipeline.

Этого достаточно, если semantic document полностью зависит от данных, которые меняют `updated_at`.

Если нет, `scan()` нужно переопределить.

Типовые случаи, когда override обязателен:

- документ зависит от связанных моделей
- документ зависит от ancestor path
- bulk updates идут raw SQL без `updated_at`
- документ зависит от computed state вне source table

## Шаг 6. Создать коллекции в Qdrant

После регистрации индексов:

```bash
php artisan vector-indexing:qdrant-create-collections
```

Для конкретного индекса:

```bash
php artisan vector-indexing:qdrant-create-collections articles
```

Если поменялись:

- dimensions
- embedding model
- vector distance
- payload layout

то нужен recreate:

```bash
php artisan vector-indexing:qdrant-create-collections articles --recreate
```

## Шаг 7. Выполнить первичный reindex

После создания коллекций нужно поставить все записи в очередь:

```bash
php artisan vector-indexing:reindex
```

Для конкретного индекса:

```bash
php artisan vector-indexing:reindex articles
```

Если вы меняли layout документа или хотите начать с чистого tracking state:

```bash
php artisan vector-indexing:reindex articles --reset-state
```

## Шаг 8. Запускать dispatch в scheduler

Пакет сам регистрирует:

```bash
php artisan vector-indexing:dispatch
```

по cron-like `everyMinute()`, когда scheduler включен конфигом пакета.

По умолчанию auto-registration включается только при `APP_ENV=production`.
Для явного override используйте `VECTOR_INDEXING_SCHEDULE_ENABLED=true|false`.

Эта команда делает:

1. release stale reservations
2. scan registered indexes
3. claim pending sync rows
4. dispatch batch jobs в очередь

То есть это entrypoint всего sync-пайплайна.

## Шаг 9. Держать рабочий queue worker

Без worker записи будут enqueue-иться, но не будут доходить до Qdrant.

Нужны:

- обычный queue worker
- таблица `job_batches` или включенный драйвер batch jobs
- доступ до Qdrant
- доступ до embeddings provider

## Шаг 10. Использовать search API

Общий entrypoint:

```php
use Init\VectorIndexing\Actions\SearchVectorIndexAction;

$results = app(SearchVectorIndexAction::class)->execute(
    indexKey: 'articles',
    query: 'laravel queues',
    filters: [
        'status' => 'published',
        'is_published' => true,
    ],
    limit: 10,
);
```

Обычно доменный пакет даёт thin wrapper action, чтобы не тянуть `indexKey` наружу:

```php
<?php

namespace Init\ArticlesVectorIndexing\Actions;

use Init\ArticlesVectorIndexing\Indexes\ArticleVectorIndex;
use Init\VectorIndexing\Actions\SearchVectorIndexAction;

class SearchArticlesAction
{
    public function __construct(
        private readonly SearchVectorIndexAction $search,
    ) {}

    public function execute(string $query, array $filters = [], ?int $limit = null)
    {
        return $this->search->execute(
            ArticleVectorIndex::KEY,
            $query,
            $filters,
            $limit,
        );
    }
}
```

## Шаг 11. Работать с search results

`SearchVectorIndexAction` возвращает уже гидрированные доменные модели.

Если это Eloquent models, на них дополнительно проставляются runtime attributes:

- `vector_index_score`
- `vector_index_payload`

Это удобно для:

- отладки релевантности
- secondary ranking
- UI badges
- логирования
