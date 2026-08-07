# init/taxonomy-vector-indexing

Тонкий доменный пакет поверх `init/vector-indexing` для `init/taxonomy`.

Что делает:

- регистрирует индекс `taxonomy_terms`
- индексирует только `TaxonomyTerm`
- собирает document text из full path, текущего name, description excerpt и child names excerpt
- вешает observer на `TaxonomyTerm` с доменной invalidation-логикой для path/children
- предоставляет action для semantic search по термам

Отдельный индекс для `Taxonomy` пакет не создает.

## Конфиг

```php
return [
    'collections' => [
        'terms' => 'taxonomy_terms',
    ],
    'text' => [
        'term_description_clip' => 500,
        'term_children_names_clip' => 500,
    ],
];
```

Env-переменные пакета:

- `TAXONOMY_VECTOR_INDEXING_TERMS_COLLECTION`
- `TAXONOMY_VECTOR_INDEXING_TERM_DESCRIPTION_CLIP`
- `TAXONOMY_VECTOR_INDEXING_TERM_CHILDREN_NAMES_CLIP`

Общие env-переменные embeddings / queue / qdrant на стороне `init/vector-indexing`.

## Search action

Пакет предоставляет:

- `Init\TaxonomyVectorIndexing\Actions\SearchTaxonomyTermsAction`

Пример:

```php
use Init\TaxonomyVectorIndexing\Actions\SearchTaxonomyTermsAction;

$results = app(SearchTaxonomyTermsAction::class)->execute(
    query: 'деревья хвойные',
    filters: [
        'taxonomy_id' => $taxonomyId,
        'parent_id' => $parentId,
    ],
    limit: 10,
);
```

## Sync и invalidation

Сложность этого индекса в том, что text документа зависит не только от самого терма, но и от:

- ancestors, потому что full path входит в document text
- direct children, потому что child names входят в document text

Поэтому основной invalidation здесь живет в observer, а не в scanner.

Observer делает селективный enqueue:

- create: текущий term + parent
- rename / move: текущий term + descendants + old/new parent
- description change: только текущий term
- delete subtree: delete для subtree ids + upsert для внешнего parent

Это сделано специально, чтобы не триггерить лишние embeddings на каждое `updated_at`.

Дефолтный scanner из `init/vector-indexing` здесь используется как консервативный safety net:

- находит новые термы
- находит удаленные термы
- находит изменения самого текущего терма по `updated_at`

Он сознательно не пытается выводить relation-driven invalidation через `ancestors` и `children`, иначе было бы слишком много мусорных reindex на платных embeddings.

Практически это означает:

- обычный runtime sync должен идти через observers
- для bulk SQL rewrite дерева лучше запускать `vector-indexing:reindex taxonomy_terms --reset-state`

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/taxonomy-vector-indexing

Taxonomy term vector index definitions and semantic search for init/taxonomy.

## Назначение

init/taxonomy-vector-indexing — Laravel/Composer package; vector indexing/search layer; taxonomy domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\TaxonomyVectorIndexing\</code>.

- Этот пакет является слоем векторной индексации. Он должен описывать индексы, observers и поисковые actions поверх базового доменного пакета.

## Установка

~~~bash
composer require init/taxonomy-vector-indexing
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\TaxonomyVectorIndexing\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\TaxonomyVectorIndexing\</code>

Конфиги пакета:
- <code>taxonomy-vector-indexing.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/SearchTaxonomyTermsAction.php</code>
- **Indexes**: <code>Indexes/TaxonomyTermVectorIndex.php</code>
- **Observers**: <code>Observers/TaxonomyTermObserver.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/TaxonomyVectorIndexingConfig.php</code>

## Основные точки расширения

Actions:
- <code>Actions/SearchTaxonomyTermsAction.php</code>

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/taxonomy ^2.0</code>
- <code>init/vector-indexing ^1.0</code>
- <code>init/core-database ^1.0</code>
- <code>init/core-filament ^1.0</code>
- <code>init/qdrant ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
