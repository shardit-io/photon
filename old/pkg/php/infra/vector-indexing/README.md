# init/vector-indexing

Инфраструктурный пакет для semantic search и vector sync в Laravel-пакетах.

Он решает не только генерацию embeddings, а весь цикл:

- текст документа -> embedding
- embedding -> Qdrant collection
- source model changes -> outbox sync
- reindex / dispatch / queue processing
- text query -> embedding query -> hydrated models

## Зачем нужен пакет

Если embeddings делать отдельно в каждом доменном пакете, быстро дублируются одни и те же куски:

- конфиг модели embeddings
- Qdrant collection provisioning
- outbox таблицы
- очередь и batch jobs
- scanner изменившихся записей
- команды `dispatch`, `reindex`, `create-collections`
- common search pipeline

`init/vector-indexing` выносит этот общий слой в одно место.

Доменный пакет поверх него должен описать только:

- какой индекс существует
- из какой модели он строится
- как собрать `text`
- как собрать `payload`
- как гидрировать search results
- как и когда enqueue-ить изменения

## Главные концепции

### 1. Vector index

`VectorIndex` это описание одного поискового индекса.

У индекса есть:

- `key()` - внутренний ключ индекса, например `locations`
- `collection()` - имя collection в Qdrant
- `payloadIndexes()` - payload indexes для Qdrant
- `loadDocuments()` - как загрузить source models и превратить их в документы
- `hydrateSearchResults()` - как превратить найденные ids обратно в модели
- `scan()` - как найти изменившиеся или удаленные записи
- `chunkDocumentIds()` - как пройти все ids для полного reindex

### 2. Vector document

Документ это unit индексации:

- `id`
- `text`
- `payload`
- `sourceUpdatedAt`

Именно текст идет в embeddings provider, а payload уходит в Qdrant для фильтрации и метаданных.

### 3. Registry

Все индексы регистрируются в `VectorIndexRegistry`.

Базовый пакет не знает про `locations`, `taxonomy`, `listing` и т.д. Он работает только с зарегистрированными индексами.

### 4. Sync pipeline

Sync работает через две таблицы:

- `vector_index_syncs` - outbox с pending/reserved sync-задачами
- `vector_index_states` - последнее успешно синхронизированное состояние записи

Это позволяет:

- безопасно переживать падения job
- не терять апдейты
- добирать bulk changes через scanner
- делать full reindex независимо от observers

Идея pipeline простая: пакет не пушит изменения в Qdrant прямо из observer или сервиса записи.
Вместо этого он сначала складывает намерение синхронизации в outbox, а потом отдельный async pipeline
спокойно и повторяемо доводит эти изменения до vector store.

Это нужно, чтобы:

- не делать тяжелую работу в HTTP request / transaction
- не зависеть только от observers
- переживать падения worker и временную недоступность Qdrant или embeddings provider
- уметь досканировать пропущенные изменения постфактум

### Что входит в sync pipeline

Нормальный поток выглядит так:

1. доменный слой кладет `UPSERT` или `DELETE` в `vector_index_syncs`
2. scheduler запускает `vector-indexing:dispatch`
3. dispatch освобождает stale reservations
4. dispatch просит индексы выполнить `scan()`
5. pending rows резервируются батчами
6. queue jobs обрабатывают reservation chunk
7. пакет upsert/delete points в Qdrant
8. `vector_index_states` обновляется или очищается
9. обработанные sync rows удаляются

### Что такое scanner

Scanner это механизм, который сам ищет рассинхрон между source data и тем, что уже было успешно
проиндексировано.

Он нужен не вместо observers, а вместе с ними.

Observers дают быстрый near-real-time enqueue при обычных изменениях модели.
Scanner дает safety net и recovery-механику на случаи, когда:

- observer не сработал
- были bulk updates
- были raw SQL изменения
- queue/job упали посередине процесса
- нужен постепенный backfill или догоняющий sync

### Что делает дефолтный scanner

Дефолтный scanner живет в [`AbstractEloquentVectorIndex`](~/rx/pkg/php/infra/vector-indexing/src/Indexes/AbstractEloquentVectorIndex)
и реализует метод `scan(int $limit)`.

Он делает две вещи:

- ищет записи, которые нужно `UPSERT`
- ищет записи, которые нужно `DELETE`

Для `UPSERT` он сравнивает source table с `vector_index_states` и enqueue-ит id, если:

- для записи еще нет state row
- в state нет `source_updated_at`
- `source.updated_at` новее, чем последнее успешно синхронизированное состояние

Для `DELETE` он берет записи из `vector_index_states`, которых уже нет в source table, и enqueue-ит их на удаление.

Иначе говоря, дефолтный scanner использует `vector_index_states` как "последнюю подтвержденную версию",
а source table как "текущее фактическое состояние". Разница между ними превращается в новые sync tasks.

### Когда дефолтного scanner достаточно

Он подходит, если:

- один документ строится из одной Eloquent model
- изменения, влияющие на документ, отражаются в `updated_at`
- удаление записи означает удаление документа из индекса

Если документ зависит не только от самой модели, а еще от relations, derived state или внешних таблиц,
дефолтный scanner уже не гарантирует корректную invalidation-логику.

### 5. Search pipeline

Поиск устроен так:

1. query string превращается в embedding
2. embedding отправляется в Qdrant
3. Qdrant возвращает ids и payload
4. пакет гидрирует ids обратно в модели
5. модели возвращаются в том же порядке, что и Qdrant hits

## Что входит в пакет

### Конфиг

Общий конфиг лежит в `config/vector-indexing.php`.

Главные секции:

- `embeddings`
- `qdrant`
- `sync`
- `search`

### Таблицы

Пакет создает:

- `vector_index_states`
- `vector_index_syncs`

`index_key + subject_id` являются уникальной парой. Это важно: одна и та же source record может жить в нескольких индексах.

### Команды

- `php artisan vector-indexing:qdrant-create-collections`
- `php artisan vector-indexing:dispatch`
- `php artisan vector-indexing:reindex`

### Основные actions

- `GenerateEmbeddingsAction`
- `CreateVectorIndexCollectionsAction`
- `DispatchVectorIndexSyncBatchAction`
- `SyncVectorIndexChunkAction`
- `SearchVectorIndexAction`

Подробно: [docs/actions.md](~/rx/pkg/php/infra/vector-indexing/docs/actions.md)

## ENV переменные

### Embeddings

- `VECTOR_INDEXING_PROVIDER`
- `VECTOR_INDEXING_MODEL`
- `VECTOR_INDEXING_DIMENSIONS`
- `VECTOR_INDEXING_CACHE`
- `VECTOR_INDEXING_CACHE_SECONDS`

### Qdrant

- `VECTOR_INDEXING_QDRANT_VECTOR_NAME`
- `VECTOR_INDEXING_QDRANT_DISTANCE`

### Sync / Queue

- `VECTOR_INDEXING_SCHEDULE_ENABLED`
- `VECTOR_INDEXING_SCAN_CHUNK`
- `VECTOR_INDEXING_CLAIM_CHUNK`
- `VECTOR_INDEXING_JOB_CHUNK`
- `VECTOR_INDEXING_EMBEDDING_CHUNK`
- `VECTOR_INDEXING_STALE_RESERVATION_SECONDS`
- `VECTOR_INDEXING_QUEUE_CONNECTION`
- `VECTOR_INDEXING_QUEUE`
- `VECTOR_INDEXING_BATCH_NAME_PREFIX`

По умолчанию scheduler auto-enabled только в `APP_ENV=production`.
Для явного override используйте `VECTOR_INDEXING_SCHEDULE_ENABLED=true|false`.

### Search

- `VECTOR_INDEXING_SEARCH_LIMIT`

## SDK flow

Подробный intended flow использования пакета вынесен в отдельный документ:

- [docs/sdk-flow.md](~/rx/pkg/php/infra/vector-indexing/docs/sdk-flow.md)

Там описаны:

- создание доменного пакета поверх `init/vector-indexing`
- регистрация индекса и service provider
- invalidation через observers и scanner
- создание Qdrant collections
- reindex / dispatch / queue worker
- search API и работа с результатами

## Как выглядит lifecycle одной записи

Нормальный путь одной source record:

1. запись создается или обновляется
2. observer кладет `UPSERT` в `vector_index_syncs`
3. `vector-indexing:dispatch` резервирует pending rows
4. job грузит source model через `loadDocuments()`
5. document text превращается в embedding
6. point upsert-ится в Qdrant
7. `vector_index_states` обновляется
8. sync row удаляется

Для delete:

1. observer или scanner кладет `DELETE`
2. job удаляет point из Qdrant
3. state row удаляется
4. sync row удаляется

## Как думать про деление ответственности

### Что живет в `init/vector-indexing`

- generic config
- generic storage tables
- generic queue orchestration
- generic Qdrant create/upsert/delete/query
- generic embeddings generation
- generic reindex / dispatch команды

### Что живет в доменном пакете

- index definitions
- domain observers
- custom scanners
- domain wrappers around search
- collection naming conventions
- payload semantics

## Когда `AbstractEloquentVectorIndex` достаточно

Подходит, если:

- источник это одна Eloquent model
- document text строится из этой модели
- `updated_at` достаточно для detection
- hydration делается по `whereIn(id, ...)`

## Когда лучше писать свой `VectorIndex` с нуля

Нужно, если:

- документ строится из нескольких таблиц
- ids надо гидрировать нестандартно
- document id не равен model id
- нужен кастомный scanner
- нужен кастомный traversal для full reindex

## Практические правила

- Делай `key()` стабильным. Это identity индекса внутри sync tables.
- Не меняй dimensions без recreate collection.
- Не меняй document text layout тихо. После этого почти всегда нужен reindex.
- Payload должен быть утилитарным: только то, что реально фильтруется или нужно в debug.
- Если документ зависит от relations, продумай invalidation сразу, иначе search уйдет в stale.
- Если индексов несколько, один `subject_id` может безопасно жить в разных `index_key`.

## Типовой чеклист запуска нового индекса

1. Создать доменный пакет.
2. Описать index class.
3. Зарегистрировать index в `VectorIndexRegistry`.
4. Подключить observers.
5. При необходимости переопределить `scan()`.
6. Настроить env для embeddings / qdrant / queue.
7. Выполнить `vector-indexing:qdrant-create-collections`.
8. Выполнить `vector-indexing:reindex --reset-state`.
9. Убедиться, что queue worker и scheduler живы.
10. Подключить domain search action в приложение.

## Что пакет сознательно не делает

- не решает доменную invalidation-логику за вас
- не знает, какие filters допустимы для конкретного домена
- не строит фасады под каждый индекс автоматически
- не делает magical relation tracking

Это намеренно. Пакет должен оставаться infra-layer, а не доменным DSL.

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/vector-indexing

Shared vector indexing infrastructure for Laravel packages.

## Назначение

init/vector-indexing — Laravel/Composer package; vector indexing/search layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\VectorIndexing\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/vector-indexing
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\VectorIndexing\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\VectorIndexing\</code>

Конфиги пакета:
- <code>vector-indexing.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/ClaimVectorIndexSyncRowsAction.php</code>, <code>Actions/CreateVectorIndexCollectionsAction.php</code>, <code>Actions/DispatchVectorIndexSyncBatchAction.php</code>, <code>Actions/EnqueueVectorIndexSyncAction.php</code>, <code>Actions/GenerateEmbeddingsAction.php</code>, <code>Actions/ReleaseStaleVectorIndexSyncReservationsAction.php</code>, <code>Actions/ResetVectorIndexTrackingAction.php</code>, <code>Actions/ScanVectorIndexesAction.php</code>, ...и еще 2
- **Commands**: <code>Commands/CreateVectorIndexCollectionsCommand.php</code>, <code>Commands/DispatchVectorIndexSyncCommand.php</code>, <code>Commands/ReindexVectorIndexesCommand.php</code>
- **Contracts**: <code>Contracts/VectorIndex.php</code>
- **Enums**: <code>Enums/VectorIndexSyncOperation.php</code>, <code>Enums/VectorIndexSyncStatus.php</code>
- **Exceptions**: <code>Exceptions/UnknownVectorIndexException.php</code>
- **Indexes**: <code>Indexes/AbstractEloquentVectorIndex.php</code>
- **Jobs**: <code>Jobs/ProcessVectorIndexSyncChunkJob.php</code>
- **Models**: <code>Models/VectorIndexState.php</code>, <code>Models/VectorIndexSync.php</code>
- **Registry**: <code>Registry/VectorIndexRegistry.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/QdrantPayloadFilterFactory.php</code>, <code>Support/VectorIndexingConfig.php</code>
- **ValueObjects**: <code>ValueObjects/VectorDocument.php</code>

## Основные точки расширения

Actions:
- <code>Actions/ClaimVectorIndexSyncRowsAction.php</code>
- <code>Actions/CreateVectorIndexCollectionsAction.php</code>
- <code>Actions/DispatchVectorIndexSyncBatchAction.php</code>
- <code>Actions/EnqueueVectorIndexSyncAction.php</code>
- <code>Actions/GenerateEmbeddingsAction.php</code>
- <code>Actions/ReleaseStaleVectorIndexSyncReservationsAction.php</code>
- <code>Actions/ResetVectorIndexTrackingAction.php</code>
- <code>Actions/ScanVectorIndexesAction.php</code>
- <code>Actions/SearchVectorIndexAction.php</code>
- <code>Actions/SyncVectorIndexChunkAction.php</code>

Models:
- <code>Models/VectorIndexState.php</code>
- <code>Models/VectorIndexSync.php</code>

Commands:
- <code>Commands/CreateVectorIndexCollectionsCommand.php</code>
- <code>Commands/DispatchVectorIndexSyncCommand.php</code>
- <code>Commands/ReindexVectorIndexesCommand.php</code>

## Данные

Миграции:
- <code>0010_01_01_001001_create_vector_indexing_tables.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/qdrant ^1.0</code>

Внешние runtime-зависимости:
- <code>laravel/ai ^0.2.8 || ^0.3</code>
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
