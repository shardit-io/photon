# init/locations-vector-indexing

Тонкий доменный пакет поверх `init/vector-indexing` для `init/locations`.

Что делает:

- регистрирует два индекса: `locations` и `location_countries`
- описывает text/payload/indexes для Qdrant
- вешает observers на `Location` и `LocationCountry`
- предоставляет actions для semantic lookup

Общий orchestration слой теперь живет в `init/vector-indexing`:

- генерация embeddings
- sync/outbox/state таблицы
- scheduler
- queue jobs
- generic команды reindex / dispatch / create-collections

## Конфиг

```php
return [
    'collections' => [
        'locations' => 'locations',
        'countries' => 'location_countries',
    ],
];
```

Env-переменные пакета:

- `LOCATIONS_VECTOR_INDEXING_LOCATIONS_COLLECTION`
- `LOCATIONS_VECTOR_INDEXING_COUNTRIES_COLLECTION`

Общие env-переменные embeddings / queue / qdrant теперь на стороне `init/vector-indexing`:

- `VECTOR_INDEXING_PROVIDER`
- `VECTOR_INDEXING_MODEL`
- `VECTOR_INDEXING_DIMENSIONS`
- `VECTOR_INDEXING_QDRANT_VECTOR_NAME`
- `VECTOR_INDEXING_QDRANT_DISTANCE`
- `VECTOR_INDEXING_QUEUE_CONNECTION`
- `VECTOR_INDEXING_QUEUE`

## Команды

Создать коллекции:

```bash
php artisan vector-indexing:qdrant-create-collections
php artisan vector-indexing:qdrant-create-collections locations --recreate
php artisan vector-indexing:qdrant-create-collections location_countries --recreate
```

Полный reindex:

```bash
php artisan vector-indexing:reindex
php artisan vector-indexing:reindex --reset-state
php artisan vector-indexing:reindex locations
php artisan vector-indexing:reindex location_countries
```

Ручной запуск диспетчера:

```bash
php artisan vector-indexing:dispatch
```

## Search actions

Пакет предоставляет:

- `Init\LocationsVectorIndexing\Actions\SearchLocationsAction`
- `Init\LocationsVectorIndexing\Actions\SearchLocationCountriesAction`

Пример:

```php
use Init\LocationsVectorIndexing\Actions\SearchLocationsAction;

$results = app(SearchLocationsAction::class)->execute(
    query: 'алматы центр',
    filters: [
        'country_id' => $countryId,
        'parent_id' => $parentId,
    ],
    limit: 10,
);
```

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/locations-vector-indexing

Locations vector index definitions and semantic search for init/locations.

## Назначение

init/locations-vector-indexing — Laravel/Composer package; vector indexing/search layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\LocationsVectorIndexing\</code>.

- Этот пакет является слоем векторной индексации. Он должен описывать индексы, observers и поисковые actions поверх базового доменного пакета.

## Установка

~~~bash
composer require init/locations-vector-indexing
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\LocationsVectorIndexing\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\LocationsVectorIndexing\</code>

Конфиги пакета:
- <code>locations-vector-indexing.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/SearchLocationCountriesAction.php</code>, <code>Actions/SearchLocationsAction.php</code>
- **Indexes**: <code>Indexes/LocationCountryVectorIndex.php</code>, <code>Indexes/LocationVectorIndex.php</code>
- **Observers**: <code>Observers/LocationCountryObserver.php</code>, <code>Observers/LocationObserver.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/LocationsVectorIndexingConfig.php</code>

## Основные точки расширения

Actions:
- <code>Actions/SearchLocationCountriesAction.php</code>
- <code>Actions/SearchLocationsAction.php</code>

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/locations ^1.0</code>
- <code>init/vector-indexing ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
