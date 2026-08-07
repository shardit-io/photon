# Actions

Ниже actions пакета, которые можно вызывать из других пакетов или из app layer.

## Public entrypoints

### `EnqueueVectorIndexSyncAction`

Ставит запись или набор записей в outbox `vector_index_syncs`.

Когда использовать:

- в observers после `saved` / `deleted`
- в доменных сервисах после bulk-операций
- в кастомных scanners

Методы:

- `enqueue(string $indexKey, string $subjectId, VectorIndexSyncOperation $operation): int`
- `enqueueMany(string $indexKey, array $subjectIds, VectorIndexSyncOperation $operation): int`

Что делает:

- нормализует и дедуплицирует `subjectIds`
- пишет `UPSERT` или `DELETE` в `vector_index_syncs`
- использует `insertOrIgnore`, чтобы не плодить дубликаты pending sync rows

Это основной action для invalidation.

### `SearchVectorIndexAction`

Выполняет semantic search по зарегистрированному индексу.

Сигнатура:

- `execute(string $indexKey, string $query, array $filters = [], ?int $limit = null): Collection`

Что делает:

- генерирует embedding для query
- отправляет search-запрос в Qdrant
- применяет payload filters
- гидрирует найденные ids обратно в доменные модели
- сохраняет порядок результатов как в Qdrant
- для Eloquent-моделей дописывает `vector_index_score` и `vector_index_payload`

Когда использовать:

- в thin wrapper action доменного пакета
- в application service, который строит search use case
- в API layer, если доменный wrapper пока не вынесен

Обычно наружу не отдают сырой `indexKey`, а оборачивают в доменный action вроде `SearchArticlesAction`.

### `CreateVectorIndexCollectionsAction`

Создает Qdrant collections и payload indexes для зарегистрированных vector indexes.

Сигнатура:

- `execute(?array $indexKeys = null, bool $recreate = false): array`

Что делает:

- берет dimensions, distance и vector name из конфига
- создает collection для каждого индекса
- при `recreate=true` удаляет существующую collection перед созданием
- создает payload indexes, если они описаны индексом

Когда использовать:

- из install/setup скриптов
- из админских use case
- из artisan-команд и deployment tooling

Обычно вызывается через `vector-indexing:qdrant-create-collections`, но action пригоден и напрямую.

### `GenerateEmbeddingsAction`

Генерирует embeddings для набора строк через настроенный provider.

Сигнатура:

- `execute(array $inputs): array`

Что делает:

- использует `provider`, `model` и `dimensions` из конфига
- поддерживает cache, если он включен
- возвращает embeddings в том же порядке, что и входные строки

Когда использовать:

- если нужно переиспользовать тот же embeddings provider вне sync/search pipeline
- если доменный пакет строит дополнительный vector-related use case

Важно: это низкоуровневый infra action. Обычно app layer работает через search или sync actions уровнем выше.

## Sync orchestration

### `ScanVectorIndexesAction`

Просит зарегистрированные индексы просканировать source data и enqueue-ить найденные изменения.

Сигнатура:

- `execute(?array $indexKeys = null, ?int $limit = null): int`

Что делает:

- проходит по зарегистрированным индексам
- вызывает их `scan($limit)`
- суммирует количество поставленных в очередь записей

Когда использовать:

- в scheduler entrypoint
- в ручном recovery flow
- в служебных admin/job сценариях

### `DispatchVectorIndexSyncBatchAction`

Забирает pending sync rows и отправляет обработку в queue batch.

Сигнатура:

- `execute(?int $claimChunk = null, ?int $jobChunk = null): array`

Что делает:

- резервирует кусок pending rows через `ClaimVectorIndexSyncRowsAction`
- режет их на job chunks
- создает `Bus::batch(...)`
- учитывает `queue_connection`, `queue` и `batch_name_prefix` из конфига

Когда использовать:

- в scheduler-команде
- в custom orchestration, если нужен ручной старт sync batch

### `ReleaseStaleVectorIndexSyncReservationsAction`

Возвращает зависшие `reserved` rows обратно в `pending`.

Сигнатура:

- `execute(): int`

Что делает:

- находит rows со старым `reserved_at`
- сбрасывает reservation token
- переводит их обратно в `pending`

Когда использовать:

- перед очередным dispatch
- в recovery/maintenance сценариях

### `ResetVectorIndexTrackingAction`

Удаляет tracking state и pending sync rows для одного или нескольких индексов.

Сигнатура:

- `execute(?array $indexKeys = null): array`

Что делает:

- чистит `vector_index_states`
- чистит `vector_index_syncs`
- умеет работать по всем индексам или по выборке

Когда использовать:

- перед полным reindex
- при миграции layout документа
- при пересборке индекса с нуля

Это destructive action. Обычно его вызывают только из maintenance flow.

## Internal pipeline actions

Эти actions тоже доступны через контейнер, но обычно их не вызывают напрямую из app layer.

### `SyncVectorIndexChunkAction`

Обрабатывает уже зарезервированный набор sync rows.

Что делает:

- группирует rows по `index_key`
- грузит документы через `loadDocuments()`
- генерирует embeddings
- upsert/delete points в Qdrant
- обновляет `vector_index_states`
- удаляет обработанные `vector_index_syncs`

Нормальный entrypoint для него не app layer, а `ProcessVectorIndexSyncChunkJob`.

### `ClaimVectorIndexSyncRowsAction`

Резервирует `pending` rows для дальнейшей обработки.

Что делает:

- выбирает pending rows с `FOR UPDATE SKIP LOCKED`
- выдает `reservation_token`
- переводит rows в `reserved`

Это внутренний orchestration primitive для `DispatchVectorIndexSyncBatchAction`.
