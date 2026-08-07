# init/publication-vector-indexing

Тонкий доменный пакет поверх `init/vector-indexing` для `init/publication`.

Что делает:

- регистрирует индекс `publications`
- индексирует модель `Init\Publication\Models\Publication`
- собирает document text из `entity_code`, `title`, `excerpt` и `content`
- вешает observer на публикацию для enqueue `UPSERT` / `DELETE`
- предоставляет action для semantic search по публикациям

## Конфиг

```php
return [
    'collections' => [
        'publications' => 'publications',
    ],
    'text' => [
        'excerpt_clip' => 500,
        'content_clip' => 4000,
    ],
];
```

Env-переменные пакета:

- `PUBLICATION_VECTOR_INDEXING_PUBLICATIONS_COLLECTION`
- `PUBLICATION_VECTOR_INDEXING_EXCERPT_CLIP`
- `PUBLICATION_VECTOR_INDEXING_CONTENT_CLIP`

Общие env-переменные embeddings / queue / qdrant находятся на стороне `init/vector-indexing`.

## Search action

Пакет предоставляет:

- `Init\PublicationVectorIndexing\Actions\SearchPublicationsAction`

Пример:

```php
use Init\PublicationVectorIndexing\Actions\SearchPublicationsAction;

$results = app(SearchPublicationsAction::class)->execute(
    query: 'обзор рынка',
    filters: [
        'entity_code' => 'blog',
        'status' => 'published',
    ],
    limit: 10,
);
```

## Примечание

Пакет рассчитан на base package `init/publication` с namespace `Init\Publication`.
Если модель или enum статуса в базовом пакете будут отличаться, достаточно поправить только index/observer слой.

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/publication-vector-indexing

Publication vector index definitions and semantic search for init/publication.

## Назначение

init/publication-vector-indexing — Laravel/Composer package; vector indexing/search layer; publication domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\PublicationVectorIndexing\</code>.

- Этот пакет является слоем векторной индексации. Он должен описывать индексы, observers и поисковые actions поверх базового доменного пакета.

## Установка

~~~bash
composer require init/publication-vector-indexing
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\PublicationVectorIndexing\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\PublicationVectorIndexing\</code>

Конфиги пакета:
- <code>publication-vector-indexing.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/SearchPublicationsAction.php</code>
- **Indexes**: <code>Indexes/PublicationVectorIndex.php</code>
- **Observers**: <code>Observers/PublicationObserver.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/PublicationVectorIndexingConfig.php</code>

## Основные точки расширения

Actions:
- <code>Actions/SearchPublicationsAction.php</code>

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/publication ^2.0</code>
- <code>init/vector-indexing ^1.0</code>
- <code>init/qdrant ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
