# Versioned-state audit — архитектурные и реализационные пробелы

Источники-эталоны: [todo/history/versioned-state.md](history/versioned-state.md), [todo/history/versioned-state-plan.md](history/versioned-state-plan.md).

Дата проведения: 2026-05-18. Аудит выполнен в четыре параллельных потока: (1) foundation-core (event store, command bus, projector, replay context, PII, references), (2) Filament-адаптер + Releases, (3) Sagas / Temporal / Operations, (4) Schema evolution / Rebuild / Migration / Audit / Time-travel / Async / CRDT.

В аудит включены **только реальные пробелы**, обнаруженные сверкой кода с design-doc'ом и плана. Корректно реализованное (опт-concurrency, replay-context try/finally, snapshot invalidation on correction, ReadOnlyProjection coverage, PII crypto-shredding, BindingKind полный набор, release_aggregate_versions как отдельная таблица, mark-then-rebase для drafts, scheduled releases через Temporal, события Publication, и т.д.) — в репорт не вынесено, но перечислено отдельным блоком ниже.

Итог: **5 CRITICAL, 7 HIGH, 13 MEDIUM, 6 LOW** (включая 1 SUSPECTED LOW).

---

## Status reconciliation — 2026-06-07

Этот файл ниже сохраняет исходный аудит от 2026-05-18 как исторический снимок.
Для v1 acceptance текущим статусом считается этот reconciliation-блок, а не
устаревшие severity-заголовки ниже.

Resolved / no longer v1 blockers:

- **C1/C2 Read-your-writes** — HTTP create/save/resolve paths now return and
  honor `lastRecordedEventId`; `AggregateStateReadBarrier::catchUp()` drains
  pending projector outbox rows through `OutboxWorker::runForProjectors()`.
  Code: `CreatePhotonPageController`, `SavePhotonPageController`,
  `ResolvePhotonPageController`, `AggregateStateReadBarrier`. Tests:
  `ReadYourWritesHttpTest`, `ReadYourWritesGuardCatchUpTest`.
- **C3 Partition rotation scan** — live month discovery uses aggregate SQL
  (`COUNT`, `MIN`, `MAX`, `GROUP BY month`) in
  `VersionedState/Async/PartitionManager::observedLiveMonths()`.
- **C4 DocumentBody no-concurrency** — `DocumentBody` is a separate
  `NoConcurrencyControl` aggregate; `EventStore` rejects non-null expected
  versions for that marker; `AppendDocumentBodyHandler` appends body events
  with `expectedAggregateVersion: null`. Current v1 status is recorded in
  ADR-0016.
- **C5 Temporal workflow idempotency** — `TemporalDriver::startWorkflow()`
  accepts explicit deterministic `workflowId`; `WorkflowClient` derives stable
  command/event workflow ids and normalizes duplicate-start responses. Tests:
  `WorkflowClientTest`, saga/rebuild workflow tests.
- **H1 / L2 direct-write PHPStan registration** — both
  `NoDirectWritesInFilament` and `NoDirectWritesAnywhere` are registered in
  `phpstan.neon`; `NoDirectWritesAnywhere` extends the Filament rule for the
  broader perimeter.
- **H3 snapshots** — `photon:snapshot:take`, `photon:snapshot:prune`, and
  `ReplayValidateSnapshotsCommand` are present and registered by
  `VersionedStateServiceProvider`.
- **H4 PII erase** — `photon:pii:erase` is implemented by `PiiEraseCommand`
  and coexists with `ComplianceExporter`.
- **H5 async outbox dead-letter** — `event_outbox.dead_lettered_at`,
  dead-letter lookup index, max attempts, and dead-letter marking exist in
  `OutboxWorker`.
- **M11 profile branch/profile legacy boundary** — runtime Profile workspace
  paths now read from `ProfileView`, `ProfileRevisionView`, and
  `ProfileBranchProjectionReader` only. Legacy profile tables and imported
  branch event readers are import/rebuild/audit tooling, not runtime fallback.
  Tests: `ProfileMigrationE2ETest`, `ProfileBranchProjectionBoundaryTest`,
  `profile-v1-runtime-boundary.contract.test.ts`,
  package `profile_legacy_import_test.php`.

Still tracked outside the v1 completion gate:

- Saga compensation builder ergonomics, bulk as-of batching, stale draft race
  hardening, and activity-context static enforcement remain useful follow-up
  work, but they are not blockers for the Profile v1 cutover completed here.
- ADR-0014 remains authoritative for the intentional non-ES perimeter:
  carts/orders, stock operational stores, reference data, and direct
  profile-workspace `PhotonDocument` paths stay non-ES in v1.

---

## CRITICAL

### C1. Read-your-writes сломан end-to-end для всех REST/Next.js клиентов

- **Что не так:** во всех трёх page-facing HTTP-контроллерах поле `lastRecordedEventId` в ответе захардкожено `null`. Token, на котором держится весь read-your-writes контракт из плана §16.3, никогда не уходит наружу. Вся инфраструктура `ReadYourWritesGuard` / `StickyReadStore` / `ReadBarrierRegistry` в `Async/` оказывается dead code для REST-пути.
- **Spec §16.3:** после mutating-dispatch клиент получает `last_recorded_event_id`; последующий read обязан показать состояние не старше этого event'а (sticky reads / awaiting / sync fallback).
- **Файлы:** `pkg/php/photon-foundation/photon/src/Http/Controllers/CreatePhotonPageController.php:146`, `SavePhotonPageController.php:171`, `ResolvePhotonPageController.php:110`.
- **Последствие:** пользователь сохраняет, тут же читает — может получить старое состояние, как только async projection включится. UX «сохранил → вижу» сломан системно, а не в edge-case'е.
- **Фикс:** на каждом dispatch читать `CausationContext::lastRecordedEventId()` (уже трекается) и класть в envelope ответа. Read-контроллер прогнать через `ReadYourWritesGuard::read()` с этим токеном.

### C2. `AggregateStateReadBarrier::catchUp()` бросает исключение вместо того чтобы догнать outbox — sync fallback нерабочий

- **Что не так:** `catchUp()` не дренирует outbox и не вызывает projector. Он лишь повторно проверяет `hasSatisfied()` и бросает `ReadModelBarrierUnsatisfiedException`. После исчерпания `maxAttempts` в `ReadYourWritesGuard` пользователь получает 500 после 5×200мс вместо синхронной достройки.
- **Spec §16.3:** sync-fallback гарантирует выполнение запроса даже если async projection отстаёт.
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/Async/AggregateStateReadBarrier.php:56-63`.
- **Фикс:** `catchUp()` должен вызывать `OutboxWorker::runForProjectors()` скопированно на нужный projector и aggregate ID до `$lastRecordedEventId`, затем перепроверять. Либо вынести drain в отдельный `OutboxDrainer`, инжектируемый на уровне guard'а.

### C3. `PartitionManager::syncObservedLiveMonths()` делает full unbounded table scan на каждый `rotate()`

- **Что не так:** `SELECT recorded_at, append_order FROM photon_events ORDER BY recorded_at` без LIMIT, грузит все строки в PHP-память на каждом тике cron'а. На миллионах событий — OOM и многоминутный lock contention на таблице, которую сам сервис должен защищать.
- **Spec §16.6:** партиционирование `photon_events` по месяцам с операциональным rotation — production-grade.
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/Async/PartitionManager.php:228-261`.
- **Фикс:** заменить full-scan на агрегатный SQL (`SELECT to_char(recorded_at,'YYYY-MM'), COUNT(*), MIN(append_order), MAX(append_order) GROUP BY 1`) или поддерживать инкрементальные счётчики в `photon_event_partitions` через триггеры. Для PG — discover child tables через `pg_inherits` и per-partition COUNT(*) только когда статистика stale.

### C4. CRDT `DocumentBody` — изоляция от optimistic concurrency держится на convention, не на типе

- **Что не так:** `DocumentBody extends Page extends Aggregate`. Handler передаёт `expectedAggregateVersion = null` (корректно), `DocumentBodyApplied implements DoesNotIncrementAggregateVersion` (корректно). Но **на уровне типов ничто не запрещает** будущему контрибьютору передать non-null `expectedVersion` для CRDT-агрегата, а `EventStore::append()` молча обработает это как обычный append с проверкой конкурентности.
- **Spec §17.1:** «`DocumentBody` aggregate — CRDT content. **Не использует aggregate_version для optimistic concurrency** (CRDT гарантирует безопасный merge на уровне Y.Doc'а).» Спека требует чтобы это было архитектурно-вынужденным, а не конвенциональным.
- **Файлы:** `pkg/php/photon-foundation/photon/src/Pages/Handlers/AppendDocumentBodyHandler.php:51-56`, `pkg/php/photon-foundation/photon/src/Pages/Aggregates/DocumentBody.php:12`.
- **Фикс:** ввести `CrdtAggregate` базовый класс (или маркер-интерфейс `NoConcurrencyControl`), от которого наследуется `DocumentBody`. `EventStore::append()` должен **отказывать** в non-null expected version для агрегатов с этим маркером. Тогда §17.1 — compile-time / boot-time гарантия.

### C5. Temporal workflowId не используется как idempotency key — двойные платежи возможны при retry

- **Что не так:** `TemporalDriver::startWorkflow()` принимает `workflowClass`, `taskQueue`, `searchAttributes`, `memo`, `args` — но **не принимает `workflowId`**. `WorkflowClient::start()` пробрасывает `commandId` только в search attributes / memo, не в Temporal workflow identity slot.
- **Spec §10.5:** «detection через event log или Temporal idempotency keys». Сейчас работает только первое (event_id PK), второе — нет.
- **Файлы:** `pkg/php/photon-foundation/photon/src/VersionedState/Temporal/TemporalDriver.php`, `WorkflowClient.php:82`.
- **Сценарий поломки:** `PersistedEventSagaStarter.startWorkflow()` крашнулся между «Temporal accepted start» и `markStarted()`. Retry (или ручной re-trigger из Filament Admin) — Temporal стартует второй concurrent workflow для того же domain-event'а. Два `PaymentSaga` гонятся к одному customer'у — двойное списание.
- **Фикс:** добавить `workflowId` в `TemporalDriver::startWorkflow()`. В `WorkflowClient::start()` строить детерминированный ID из `$ctx->commandId` (уже UUIDv7, уникальный по intent). `PersistedEventSagaStarter` должен передавать `$start->eventId()` + `::class` как workflowId. Temporal нативно дедуплицирует конкурентные старты с одинаковым workflowId.

---

## HIGH

### H1. `NoDirectWritesInFilament` phpstan-правило существует, но НЕ зарегистрировано в `phpstan.neon`

- **Что не так:** правило написано целиком, покрывает `save/update/delete/create/upsert` и все builder write-методы на классах в namespace `\Filament\` или путь содержит `\Filament\`. Но в `phpstan.neon` зарегистрирован только `NoDirectWritesAnywhere` — для `NoDirectWritesInFilament` записи нет.
- **Spec §3.6:** «Запрет на `Model::update()`, `Model::create()`, `->save()` в `app/Filament/**`».
- **Файлы:** `pkg/php/photon-foundation/photon/phpstan/Rules/NoDirectWritesInFilament.php`, `pkg/php/photon-foundation/photon/phpstan.neon:27`.
- **Почему это плохо:** dead code в security/correctness правиле опаснее отсутствия правила — даёт false confidence что perimeter защищён. Runtime guard через `DispatchesEventSourcedMutations` ловит стандартные lifecycle-hooks Filament, но custom pages и переопределённые методы могут обойти. Static-rule — backstop, которого сейчас нет.
- **Фикс:** добавить service-блок для `Init\Photon\PhpStan\Rules\NoDirectWritesInFilament` с тегом `phpstan.rules.rule` в `phpstan.neon`. Перед регистрацией — решить overlap с `NoDirectWritesAnywhere` (см. L2): либо удалить filament-rule если anywhere-rule перекрывает, либо дать разные error identifier'ы.

### H2. Compensation step-ordering реализуется руками в каждой саге — нет framework-tracker'а

- **Что не так:** `Saga.php` — двухстрочный marker-класс. Нет `addStep()` / `withCompensation()` примитивов. В `PaymentSaga.php:64-78` compensation sequence (`refundPayment → releaseOrderStock → cancelOrder → recordPaymentFailure`) — императивный и захардкоженный.
- **Spec §10.4:** «Saga при failure запускает compensation в обратном порядке завершённых шагов».
- **Файлы:** `pkg/php/photon-foundation/photon/src/VersionedState/Sagas/Saga.php`, `pkg/php/commerce-foundation/commerce-order/src/Sagas/PaymentSaga.php:64-78`.
- **Последствие:** новая сага которая добавит шаг между существующими — требует ручной перестановки compensation-блока. Каждый новый автор саги — потенциальный double-refund / skipped-compensation bug.
- **Фикс:** ввести `SagaStepPlan` builder на базе `Saga` (или standalone `CompensationChain`). При declare записывать `(forward: Closure, inverse: Closure|null)` пары. В runtime — трекать индекс последнего успешного шага; при failure автоматически вызывать inverses в обратном порядке, пропуская незапущенные.

### H3. Snapshot operational phase (Plan §15) полностью отсутствует — нет cron, retention, validation cron

- **Что не так:** `SnapshotStore.php` имеет `save()`, `loadLatestValid()`, `invalidateFrom()` — но **ни одного prune/cleanup метода**. Нет artisan-команды с `photon:snapshot` в signature. `ReplayValidateSnapshotsCommand` существует но не зашит в scheduler.
- **Spec §15:** требует (15.2) periodic cron snapshot'ов, (15.3) retention с удалением superseded/invalidated, (15.4) validation cron, (15.5) monitoring.
- **Файлы:** `pkg/php/photon-foundation/photon/src/VersionedState/SnapshotStore.php`, `pkg/php/photon-foundation/photon/src/Commands/ReplayValidateSnapshotsCommand.php`.
- **Последствие:** `aggregate_snapshots` растёт unboundedly — `invalidateFrom()` маркирует строки, но никогда не удаляет.
- **Фикс:** `photon:snapshot:take {aggregateType}`, `photon:snapshot:prune {--keep=N}`, и обе + `validate-snapshots` в scheduler с конфигурируемыми интервалами. `SnapshotStore::pruneInvalidated(int $keepDays)` для purge старых invalidated.

### H4. GDPR right-to-erasure tooling (§13.9) отсутствует

- **Что не так:** в `src/Commands/` нет команды с `pii` / `gdpr` / `erase` в signature. `PiiKeyStore::destroy()` есть и работает, key-vault инфра готова. `ComplianceExporter` экспортирует, но **не erase'ит**. Любой GDPR-запрос сейчас — manual scripting.
- **Spec §13.9:** admin-команда находит все события субъекта, destroy ключ субъекта (crypto-shredding), marker `metadata.erased = true`, compliance report.
- **Фикс:** `photon:pii:erase {subject}` — `PiiKeyStore::destroy()` + итерация `photon_events` для affected aggregate IDs (через `HasPiiSubjects`) + correction-event с erasure marker + JSON-отчёт. Добавить `erased` / `erased_at` в `EventMetadata`, expose в `ComplianceExporter`.

### H5. Outbox worker без dead-letter / max-attempts — отравленная строка блокирует очередь навсегда

- **Что не так:** `markFailure()` инкрементит `attempt_count` и backoff'ит линейно (`retryDelaySeconds * attemptCount`), но **без потолка**. Строка, постоянно бросающая (например после bad deploy со schema mismatch), будет ретраиться вечно. Worker обрабатывает в `append_order` ascending — одна отравленная строка блокирует все нижние для всех projector'ов, останавливая async-pipeline целиком.
- **Spec §16.4:** projector'ы идемпотентны, operational layer обрабатывает повторные failures корректно.
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/Async/OutboxWorker.php:289-326`.
- **Фикс:** конфигурируемый `max_attempts`. При превышении — `dead_letter` state (или отдельная `event_outbox_dead_letters` таблица), log/metric alert, worker пропускает строку. DLQ-таблица queryable и retryable после оператора.

### H6. Time-travel `AggregateReconstitutor` показывает ошибочное (pre-correction) состояние для as-of запросов

- **Что не так:** `streamAggregateUpToTime` фильтрует по `effective_at <= T`. Correction event имеет **собственный** `effective_at`, может лежать после T. Если оригинальный event был до T, а его correction — после T, as-of replay включит оригинальный (ошибочный) event и пропустит correction → пользователь увидит ошибочное состояние, которое уже исправлено.
- **Spec §14.6:** «correction events до T (показывает исправленное состояние, не ошибочное)» — явно перечислено как required edge case.
- **Файлы:** `pkg/php/photon-foundation/photon/src/VersionedState/History/OrderedEventRowSource.php:52-59`, `pkg/php/photon-foundation/photon/src/VersionedState/TimeTravel/AggregateReconstitutor.php:53`.
- **Фикс:** correction-events (идентифицируются по `metadata.is_correction = true` и `metadata.corrects_event_id`) включать в as-of replay если **целевой** event попадает в окно, независимо от effective_at самого correction. Нужен secondary pass или JOIN.

### H7. `StoredEventHydrator` хардкодит domain-класс в infrastructure-слой

- **Что не так:** `StoredEventHydrator` (core infra, дисериализует **каждое** событие безотносительно домена) импортирует и `instanceof`-чекает `Init\Photon\Pages\Events\DocumentBodyApplied` для metadata-backfill (миграция `payload.locale` → `metadata.body_locale`).
- **Spec §15 / SOLID:** infrastructure layer должен быть domain-agnostic. Backfill логика должна жить в upcaster'е или `StoredEventEnvelope` migration hook'е.
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/StoredEventHydrator.php:7,37-42`.
- **Последствие:** каждое будущее domain-event требующее похожей миграции — добавится в тот же файл, утягивая hydration в domain-зависимости. Foundation становится непротестируемым изолированно от Pages.
- **Фикс:** v1→v2 upcaster для `DocumentBodyApplied` мигрирующий `payload.locale` в metadata. Удалить 6-строчный shim из `StoredEventHydrator`. Если как-то нужен общий generic hook — интерфейс-маркер `NeedsMetadataBackfill`, без import конкретного класса.

---

## MEDIUM

### M1. `BulkActionDispatcher.rootContext()` молча отбрасывает caller-supplied `operationId`

- **Что не так:** trusted-caller branch (lines 312–317) создаёт новый `WorkflowContext` с `operationId: null`, теряя parent operationId если caller передал свой. Bulk's own `operationId` (line 47) пробрасывается в commands корректно — то есть §4.4 satisfied, но nesting под parent operation сломан.
- **Файл:** `pkg/php/photon-foundation/photon/src/Filament/Bulk/BulkActionDispatcher.php:312-317`.
- **Последствие:** scheduled workflows (`ScheduledReleaseWorkflow`) или composite operations вызывающие bulk с workflowContext'ом, несущим parent operationId, теряют nesting в operation log → broken causal tracing и compensation tree.
- **Фикс:** в trusted-branch сохранять `$workflowContext->operationId` в `baseContext` вместо замены на null.

### M2. `StaleDraftDetector.markReleaseImpact` — race на concurrent publishes к одному aggregate'у

- **Что не так:** проверка `if ($projection->{$staleColumn} !== null) continue;` читает проекцию вне scope event-store row-lock'а. Два concurrent `ReleasePublisher::publish()` для releases A и B, оба касающиеся aggregate X, оба могут пройти stale-check до того как чей-то `DraftMarkedStale` спроецирован → оба append'ят `DraftMarkedStale` с тем же `expectedVersion`. Так как event `DoesNotIncrementAggregateVersion`, DB-уникальность не enforce'ится → два события в стриме.
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/Releases/StaleDraftDetector.php:42-65`.
- **Последствие:** дубль уведомлений + `releasedChangedPaths` от двух releases могут разойтись → auto-rebase увидит only one release's changes как stale-reason.
- **Фикс:** `SELECT FOR UPDATE` на projection row перед append'ом, или `pg_advisory_xact_lock` на `(aggregate_type, aggregate_id)` в начале `markReleaseImpact`. Альтернатива — агрегировать changedPaths из нескольких триггеров в одно событие если оно уже есть.

### M3. Snapshot auto-creation срабатывает ровно один раз за всё время aggregate'а

- **Что не так:** условие `previousVersion < snapshotThreshold && nextVersion >= snapshotThreshold` (default 100). После v100 — больше никогда. Aggregate'ы на v200/v500/v1000 — без автоматических snapshot'ов.
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/EventStore.php:249-255` (`maybeWriteSnapshot:737`).
- **Последствие:** document body на v500 cold-replay'ит 400 событий после v100-snapshot — выигрыш от snapshot'ов аннулирован.
- **Фикс:** `nextVersion > 0 && nextVersion % snapshotThreshold === 0` (на каждом кратном threshold), или interval-based `(nextVersion - previousSnapshotVersion) >= snapshotThreshold`.

### M4. `photon_event_write_guards` unique constraint допускает NULL-коллизии для non-bumping events

- **Что не так:** UNIQUE на `(guard_aggregate_type, guard_aggregate_id, guard_aggregate_version)`. Стандартная SQL NULL-семантика: PG не считает NULL дубликатом. `DoesNotIncrementAggregateVersion` events вставляются со всеми тремя колонками NULL → две correction-event'ы в гонке оба проходят constraint.
- **Файл:** `pkg/php/photon-foundation/photon/database/migrations/2026_05_16_000000_enable_monthly_photon_event_partitions.php:21-24`.
- **Замечание:** runtime — advisory lock + FOR UPDATE покрывает гонку. Это defense-in-depth gap на уровне schema.
- **Фикс:** либо документировать как сознательный trade-off (corrections не bump'ят, NULL-rows сознательно unguarded), либо partial unique index на `(event_id) WHERE guard_aggregate_type IS NULL` — хотя бы предотвратит одинаковый event дважды.

### M5. `IsLegacyImported` upcaster bypass завязан на PHP-класс, не на metadata-флаг

- **Что не так:** `StoredEventHydrator:25` чекает `is_subclass_of($eventClass, IsLegacyImported::class)`. Структурная проверка на класс. Если разработчик эмитит обычный event (не extending `LegacyDataImportedEvent`) с `metadata.is_legacy = true` (через correction flow или manual backdate) — hydrator всё равно прогонит через upcaster, может покорёжить payload. И обратно — нет boot-time assertion что классы implementing `IsLegacyImported` всегда appendятся с `isLegacy=true`.
- **Spec §12.1:** legacy events bypass upcaster, несут `metadata.is_legacy = true`.
- **Фикс:** канонический signal — `$storedEvent->metadata['is_legacy'] ?? false`. Либо boot-time assertion что каждый `IsLegacyImported` class всегда эмиттится с флагом. Не полагаться на два независимо drift'ующих сигнала.

### M6. `photon:replay:catch-up` не освобождает throttle lease при alarm/исключении

- **Что не так:** `OperationalGuards::recordBatch()` вызывает `alarm()` (бросает `LogicException`) если lag не уменьшается `stalledIterations` итераций (10) или превышен `maxDurationSeconds` (14400). `catch (\Throwable)` блок в command рендерит failure и возвращает FAILURE, но **не вызывает** `guards->releaseThrottleLease()`. Lease висит до естественного expire (default 900s) → bulk-операции заблокированы 15 минут после уже alarmed rebuild'а.
- **Файлы:** `pkg/php/photon-foundation/photon/src/Commands/ReplayCatchUpCommand.php:48-69`, `OperationalGuards.php:254`.
- **Фикс:** `finally { $guards->releaseThrottleLease($operationId); }` вокруг loop'а — все exit paths (normal, alarm, exception, iteration overflow) освобождают lease.

### M7. Profile DAG legacy migration (`ProfileImportLegacyCommand`) обходит `LegacyImporter` framework

- **Что не так:** `ProfileImportLegacyCommand` вызывает `app(Kernel::class)->call(...)` (line 244) — делегирует в Laravel artisan, **не** через abstract `LegacyImporter::handle()`. Дубль-import detection (`isDuplicateLegacyImport`), operation tracking, `assertAppendPlan`, progress snapshots — всё bypass.
- **Spec §12.4:** profile/page migration через стандартный `LegacyImporter` со всеми операциональными гарантиями.
- **Файл:** `pkg/php/photon-foundation/photon/src/Profile/Console/ProfileImportLegacyCommand.php`.
- **Фикс:** переписать в наследника `LegacyImporter`, реализовать `definition()` / `mapRow()`. Если уже использовался в production — план аккуратного cutover (изменение duplicate-detection ключа может вызвать double-import).

### M8. `BulkAsOfQuery::findMany()` — O(N) serial replays без батчинга

- **Что не так:** обнаруживает aggregate IDs scan'ом `photon_events`, грузит one-by-one через `AsOfQuery::find()` в цикле. Нет батчинга, нет parallel hint, нет пагинации.
- **Spec §14.2:** bulk as-of должно быть операционно-жизнеспособным («каталог как был в марте»).
- **Файл:** `pkg/php/photon-foundation/photon/src/VersionedState/TimeTravel/BulkAsOfQuery.php:24-36`.
- **Последствие:** 10k продуктов = 10k serial replays в одном request'е → таймаут.
- **Фикс:** `chunkSize` parameter, документировать `findMany()` как generator для CLI/background. Для HTTP — `findManyPage()` пагинированный. Использовать snapshot proximity (§14.5).

### M12. `CausationChainTest` не покрывает saga-triggered causation path

- **Что не так:** тест валидирует happy-path (correlated + chained causation для двух последовательных append'ов в одном command-scope), но **не** тестирует saga-triggered events: когда Temporal activity dispatch'ит команду, `causation_id` должен указывать на event, запустивший сагу, не на null и не на unrelated prior append.
- **Spec / Cross-cutting:** «Causation chain integrity — каждый command/event тестом проверяет причинно-следственные ID».
- **Файл:** `tests/laravel/tests/Feature/Photon/VersionedState/Foundation/CausationChainTest.php`.
- **Последствие:** если внутри Temporal activity stub `CausationContext::withCommand()` не входит правильно — saga correlation drift не ловится регрессией. Связано с C5, но это отдельный test coverage gap.
- **Фикс:** test case — activity вызывает `CommandBus::dispatch()` в `WorkflowContext`-seeded scope; assert что `causation_id` результирующего event равен saga trigger event ID.

### M13. Нет static/runtime enforcement что `PhotonActivity` вызывается только изнутри workflow context

- **Что не так:** `ActivityDispatchContextRule` ловит raw `CommandBus::dispatch` / `EventStore::append` внутри `PhotonActivity`, требуя идти через `$this->dispatch()` / `$this->recordEvent()`. Но ничего не запрещает вызывать `PhotonActivity` subclass **снаружи** workflow context (queued job, CLI, тестовый код) — в этом случае `WorkflowContext::current()` вернёт null и all correlation propagation сломается тихо.
- **Spec §2.14:** lint warning для activity делающей dispatch без `WorkflowContext::current()`.
- **Файлы:** `pkg/php/photon-foundation/photon/phpstan/Rules/ActivityDispatchContextRule.php`, `phpstan.neon`.
- **Фикс:** runtime assertion в `PhotonActivity::dispatch()` проверяющий `WorkflowContext::isBound()`. Для static — правило детектирующее instantiation/invocation `PhotonActivity` subclass вне `PhotonWorkflow` body.

### M10. CRDT cold-storage silently destroys superseded snapshots при unconfigured archive + v1 inline blob'ы остались в event log

- **Что не так (часть 1):** `YDocBlobStore::archiveSupersededSnapshot()` no-op'ит когда `photon.versioned_state.partitions.archive_storage` не сконфигурирован (lines 121-122: `if ($archiveDisk === '' || $archivePrefix === '') return;`). В этом сценарии каждый `AppendDocumentBody` который replace'ит предыдущий snapshot — **навсегда удаляет** old permanent blob через `Storage::disk($archiveDisk)->delete($key)` без архива, без warning'а, без audit trail.
- **Что не так (часть 2):** `DocumentBodyAppliedV1ToV2Upcaster:21-22` материализует старый `yjsUpdateBlob` прямо в `inline://base64(...)` внутри event payload. То есть v1 события в event log несут full raw blob inline — exactly то что §17.4 запрещает (event log распухает в МБ-строки).
- **Spec §17.4:** payload только reference, blobs в permanent S3, cold-storage retention для старых snapshot'ов.
- **Файлы:** `pkg/php/photon-foundation/photon/src/Pages/Crdt/YDocBlobStore.php:112-148`, `pkg/php/photon-foundation/photon/src/Pages/Upcasters/DocumentBodyAppliedV1ToV2Upcaster.php:21-22`.
- **Фикс:** (1) при unconfigured `archiveDisk` — log warning и retain permanent blob, deletion только после confirmed archive. (2) backfill-команда: читает v1 `inline://` events, грузит blob в permanent storage, эмитит correction event замещающий `inline://` URL на `s3://`.

### M11. `photon_profile_branches` не read-only — двойной write-path без архитектурного разграничения

- **Что не так:** `photon_profile_branches` используется одновременно как (а) legacy DAG-таблица (writable через `WebsiteProfileBranch` Eloquent-модель) и (б) ES projection-таблица (writable из `ProfileProjector` через `DB::table('photon_profile_branches')->insert(...)` lines 166, 262, 304, 383, 397). В отличие от `photon_profile_revisions`, у которого есть жёсткий `ReadOnlyWebsiteProfileRevisionQueryBuilder` guard, у branches **нет такого guard'а**. Разработчик, прикоснувшийся к `WebsiteProfileBranch`, не имеет runtime barrier'а против записи в ту же таблицу которой владеет projector. `WebsiteProfileManager` делает пять raw `DB::table('photon_profile_branches')->...` reads (lines 187, 198, 234, 338, 611) — без guard, без ReadOnly-wrapper.
- **Spec §12.5:** старые таблицы остаются read-only во время transition; projection-таблицы изолированы от legacy write-path.
- **Файлы:** `pkg/php/photon-foundation/photon/src/Profiles/Services/WebsiteProfileManager.php` (lines 187, 198, 234, 338, 611), `pkg/php/photon-foundation/photon/src/Profile/Projectors/ProfileProjector.php` (lines 166, 262, 304, 383, 397).
- **Фикс:** либо переименовать ES-projection таблицу (`photon_profile_branch_projections`) для hard namespace boundary, либо обернуть `WebsiteProfileBranch` тем же `ReadOnly*` guard pattern что и `WebsiteProfileRevision` — структурно запретить legacy Eloquent write-path.

### M9. `EntityCreationFailed` не зашит в авто-cleanup staging blob'ов

- **Что не так:** `StagedFileMutationCoordinator::cleanup()` (lines 56–78) вызывается **только** явно из error-path Filament-ресурса. Нет event-listener'а или saga-subscriber'а который триггерит cleanup на `EntityCreationFailed`. `TwoPhaseUploadWorkflow` (lines 18–31) роутит finalize vs cleanup на основе того что caller передал — не подписан на event.
- **Spec §10.7:** «Если EntityCreated откатывается — workflow получает `EntityCreationFailed` → cleanup staging».
- **Файлы:** `pkg/php/photon-foundation/photon/src/VersionedState/Files/StagedFileMutationCoordinator.php`, `TwoPhaseUploadWorkflow.php`.
- **Последствие:** silent resource leak. Любой Filament ресурс / command handler забывший cleanup в catch — staged blob'ы накапливаются вечно.
- **Фикс:** listener на `EntityCreationFailed` авто-вызывает `StagedFileMutationCoordinator::cleanup()`. Либо эмитить `FileCleanupRequested` из failure-path и two-phase workflow на него подписывается.

---

## LOW

### L1. `ActivityDispatchContextRule` заявлен WARNING, но фактически error-level в phpstan

- **Что не так:** docblock говорит «Severity is WARNING (not error)», но `RuleErrorBuilder::message(...)->build()` без `->nonIgnorable()` или explicit-level downgrade. По умолчанию phpstan emit'ит как error. В `phpstan.neon` нет level-override для `photon.activityDispatchContext`.
- **Файл:** `pkg/php/photon-foundation/photon/phpstan/Rules/ActivityDispatchContextRule.php:27,89-108`.
- **Последствие:** интенция (warning для legitimate compensation branches) расходится с поведением (блокирующий error). Если baselines уже скрыли — правило вообще ничего не сигнализирует.
- **Фикс:** `level: 5` override для `photon.activityDispatchContext` в neon, или заменить `message()->build()` на `message()->tip(...)` и зафиксировать intentional-warning design.

### L3. Async-projection lag budget в CI помечен provisional — enforces wrong threshold пока C1/C2 не исправлены

- **Что не так:** `.github/workflows/perf-budget.yml:12-13` явно flag'ит async-projection lag budget как «provisional». Поскольку C1/C2 (read-your-writes broken end-to-end для REST) означают что async projection реально не питает UI, текущий lag budget enforce'ит meaningless thresholds.
- **Файл:** `.github/workflows/perf-budget.yml:12-13`, `BudgetGate::defaults()`.
- **Фикс:** после фикса C1+C2, когда async projection реально матерится для UX — пересмотреть thresholds, удалить «provisional» annotation.

### L4. `pkg/php/versioned-state/` — пустой пакет-плейсхолдер

- **Что не так:** директория содержит только `vendor/` и `.rxmem.json`. Нет `composer.json`, нет `src/`. Никакой `composer.json` в workspace не ссылается на `init/versioned-state`. Код живёт в `photon-foundation/photon/src/VersionedState/`. Это stale RxMem package placeholder.
- **Архитектурно не gap**, но путает контрибьюторов («где этот пакет?»).
- **Фикс:** удалить директорию `/home/user/rx/pkg/php/versioned-state/`, обновить RxMem registry если нужно.

### L5. Нет glossary в `docs/`

- **Что не так:** `pkg/php/photon-foundation/photon/docs/` содержит только ADR'ы (0001–0015). Glossary файла нет. Project CLAUDE.md и Plan §1.10 требуют domain glossary covering aggregate / projection / projector / command / event / saga / release / correction / draft / replay / snapshot и т.д.
- **Фикс:** добавить `docs/glossary.md`. Низкая срочность, но явно прописано в правилах проекта.

### L6. (SUSPECTED) Partitions migration `down()` может фейлить на partial rollback

- **Что не так:** все 36 миграций имеют `down()`. Partitions migration's `down()` — substantial DDL reversal, реконструирует `photon_events_flat_restore` и мигрирует данные обратно. Использует `DB::statement()` с inline SQL и предполагает что `photon_events_append_order_seq` всё ещё существует. Если был partial rollback после drop/rename sequence — `down()` фейлит без явного guard'а.
- **Замечание:** suspected (не подтверждено прогоном); flag'ил потому что план явно говорит «migrations reversibility — каждая миграция имеет рабочий `down()`».
- **Фикс:** добавить guard в начале `down()`: проверить существование sequence и партиций, либо fail-fast с понятным сообщением.

### L2. `NoDirectWritesInFilament` и `NoDirectWritesAnywhere` overlap без задокументированного разграничения

- **Что не так:** оба ловят те же method calls на Model/Builder. Filament-rule — подмножество anywhere-rule по семантике. Если зарегистрировать оба — двойной violation per offending call.
- **Файлы:** `phpstan.neon`, `phpstan/Rules/NoDirectWritesInFilament.php`, `phpstan/Rules/NoDirectWritesAnywhere.php`.
- **Фикс:** решить — либо filament-rule supplement с другим error identifier и tip'ом, либо anywhere-rule уже субсюмит и filament-rule удалить (не оставлять dead code). Перед фиксом H1.

---

## Пройденные проверки (для контекста — не пробелы)

Эти инварианты были специально проверены против spec и реализованы корректно.

- **§1.8 / §2.7** Aggregate version monotonic; CorrectionEvent и InternalEvent **не** инкрементируют; partial UNIQUE INDEX на `(aggregate_type, aggregate_id, aggregate_version) WHERE bumps_aggregate_version` enforces на DB-уровне.
- **§2.10** ReplayContext `try/finally` со stack-counter; flag всегда сбрасывается после exception в projector'е (regression test есть внутри `ReplayContextTest`).
- **§2.8** Snapshot invalidation on correction — `EventStore::doAppend()` вызывает `SnapshotStore::invalidateFrom()` для `at_aggregate_version >= corrected_version` в той же DB-транзакции.
- **§2.9** `ReadOnlyProjection` перехватывает `save/delete/forceSave/forceDelete` на модели **и** все write-методы на query builder через `ReadOnlyProjectionQueryBuilder`. `Eloquent::push()` идёт через override save() — не bypass.
- **Optimistic concurrency** — `CommandBus::verifyExpectedVersion()` использует `pg_advisory_xact_lock` + `SELECT FOR UPDATE` на `photon_event_write_guards` в outer transaction. UNIQUE на `(type, id, version)` бьёт concurrent writers (см. M4 про NULL-edge-case).
- **PII crypto-shredding** — `DatabaseKeyVaultDriver::create()` чекает `destroyed_at` и бросает `PiiKeyDestroyedException`. `destroy()` для несуществующего субъекта вставляет tombstone сразу.
- **§5 References** — все четыре `BindingKind` (Live, PinnedRevision, PinnedTime, Sample) реализованы с null-safe deletion handling.
- **§2.6 Upcaster chain** — `EventStore::loadStream` корректно итерирует v→v+1→...→target с fail-fast на missing hop.
- **§3.4 EventSourcedFormState** — persist в Livewire `#[Locked]` property, не hidden field. `captureExpectedAggregateVersion()` возвращает stored version если `record_key` matches — не overwrite на tab navigation.
- **§4.1 RelationManager** — `EventSourcedRelationManager` имеет собственный `#[Locked] public array $photonEventSourcedFormState`; не трогает parent page state.
- **§4.4 Bulk shared operation_id** — `BulkActionDispatcher.run()` генерит один `operationId` (line 47), пробрасывает в каждую individual command (line 75). (Caller-supplied operationId — см. M1.)
- **§8.5 Release versioning** — миграция `create_release_aggregate_versions_table` создаёт dedicated table `(release_id, aggregate_type, aggregate_id, version)` с FK и composite PK. **Никакого JSON map**.
- **§8.5.1 Stale draft mark-then-rebase** — `ReleasePublisher` вызывает `staleDrafts.markReleaseImpact()` в транзакции. `StaleDraftDetector` использует `DraftAwareProjectionRegistry`. `DraftMarkedStale implements DoesNotIncrementAggregateVersion`. `DraftRebased` и `DraftConflictResolved` НЕ имплементят — то есть **инкрементируют** draft_aggregate_version (по спеке). `draft_base_event_id` пишется на `PublicationDraftSaved`. Auto-rebase vs 3-way merge — `array_intersect(draftChangedPaths, releasedChangedPaths)`. (См. M2 про concurrent-publish race.)
- **§8.5.3 ReleasePublisher через DraftAwareProjectionRegistry** — да, итерирует registry, не hardcoded list.
- **§8.10 Release dependency blocking** — `DependencyGate::assertPublishable()` enforces `dependsOnReleaseIds` все в `STATUS_PUBLISHED`.
- **§8.11 Scheduled releases via Temporal** — `ScheduledReleaseWorkflow extends PhotonWorkflow`, `run()` returns `\Generator`, uses `yield from $this->timer->sleepUntil()`. Не in-process scheduler.
- **§6 Publication events** — `PublicationCreated`, `PublicationDraftSaved`, `PublicationPublished`, `PublicationLivePromoted`, `PublicationArchived`, `PublicationRestored`, `PublicationCorrected` все существуют. `PublicationCorrected extends CorrectionEvent implements DoesNotIncrementAggregateVersion`.
- **§2.14 PhotonWorkflow correlation propagation** — `WorkflowContext` обязателен; search attributes установлены; activity dispatch автоматически прокидывает correlation/causation.
- **§10.3 Saga replay-safety** — все sagas чекают `ReplayContext::isReplaying()`; `AssertNoSideEffectsDuringReplay` присутствует во всех activities; phpstan rule enforces.
- **§9 Operations log** — `OperationReverter` имеет все три branch'а (state_only inverse-events, compensating Temporal workflow, irreversible reject).
- **§10.8 Webhook saga dead-letter** — реализован с retry + DLQ.
- **§Cross-cutting: Performance budget** — `BudgetGate` + `photon:perf:budget` artisan command wired в реальный CI gate `.github/workflows/perf-budget.yml` на PR и push to main, артефакты загружаются (см. L3 про provisional threshold).
- **§12.2 Settings ES migration** — `SettingsLegacyImported` event существует, `SettingsProjector` пишет в `settings_view` table; `PhotonSiteSetting` на `photon_site_settings` — legacy surface без direct writes из app code.
- **§18.1 Inspection CLI** — все 6 команд (`photon:event:show`, `photon:aggregate:show`, `photon:saga:show`, `photon:correlation:show`, `photon:correction:chain`, `photon:upcaster:test`) существуют в `pkg/php/photon-foundation/photon/src/Commands/`.
- **§4.6 Validation** — `SharedValidator` (alias `SchemaValidator`) — единый источник правды, потребляется `DispatchesEventSourcedMutations`, `EventSourcedRelationManager`, `BulkActionDefinition`, `InlineEditCommand`. Никаких parallel validators в command handler'ах.
- **§5.6 Reference resolver edge cases** — `ReferenceResolverTest` покрывает dangling (live binding с missing projection), pinned-before-creation (empty stream, PinnedTime до first event) и deleted target.
- **§2.14 Workflow context lint (часть 1)** — `WorkflowEntrypointContextRule` enforces `PhotonWorkflow` first param = `WorkflowContext`.
- **Pages — отдельные aggregate'ы** (`Document extends Page`, `DocumentBody` свой aggregate type) per §12.4.
- **`WebsiteProfileRevision` read-only** — override `save/delete/forceSave/forceDelete` → `ProfileRevisionReadonlyException`; `ReadOnlyWebsiteProfileRevisionQueryBuilder` блокирует write-методы на builder'е.

---

## Сводка по фазам плана

| Фаза | Состояние | Заметки |
|------|-----------|---------|
| 1 — Решения | OK | ADR'ы соответствуют, single-tenant scope чётко выдержан. |
| 2 — Foundation infra | OK с замечаниями | C4 (CRDT не enforce'ится на типах), H7 (domain hardcoded в hydrator), M3 (snapshot fires once), M4 (NULL collision schema). |
| 3 — Filament базовый | OK с замечаниями | H1 (phpstan rule не зарегистрирован), L2 (overlap). |
| 4 — Filament dirty corners | OK | RelationManager, Repeater, file upload через two-phase. M9 — cleanup-listener gap. |
| 5 — References | OK | Все binding_kinds реализованы. |
| 6 — Publication vertical | OK | Полный lifecycle, correction-events. |
| 7 — Cross-aggregate reads | OK | JOIN + denormalized patterns. |
| 8 — Releases | OK с замечаниями | M1 (operationId drop), M2 (concurrent-publish race). Dedicated versions table — корректно. |
| 9 — Operations log | OK | Reversibility classification, OperationReverter все три branch. |
| 10 — Sagas/Temporal | OK с замечанием | C5 (workflowId не используется для idempotency), H2 (no compensation tracker), L1 (phpstan severity intent). |
| 11 — Schema evolution / rebuild | OK с замечаниями | M6 (catch-up не освобождает lease). Operational guarantees в коде есть, но finally-cleanup отсутствует. |
| 12 — Migration | Частично | M7 (Profile import bypass), M11 (branches не read-only), M5 (legacy bypass keyed wrong), большая часть legacy importer реализована корректно. Pages — отдельный aggregate (`Document`/`DocumentBody`), `ProfileSnapshotImported`/`ProfileBranchImported`/`ProfileAuditImported` все существуют. `WebsiteProfileRevision` корректно read-only. |
| 13 — Audit surfacing | OK на сервис-уровне | H4 (GDPR erasure tool отсутствует). Filament UI panels — out of audit scope. |
| 14 — Time-travel | Сломано на edge | H6 (correction events игнорируются если их effective_at > T), M8 (no batching). |
| 15 — Snapshots operational | **Отсутствует** | H3 — нет cron'а, retention'а, validation cron'а зашитого в scheduler. Инфра-методы есть, wiring нет. |
| 16 — Async projections | Сломано на интеграции | **C1, C2** — read-your-writes контракт не подключен к REST-контроллерам; sync fallback throws вместо drain. H5 — outbox DLQ отсутствует. C3 — partition manager full-scan. |
| 17 — CRDT | OK с замечаниями | C4 — separation Document/DocumentBody на уровне конвенции, не типа. M10 — cold-storage silently destroys blob'ы при unconfigured archive + v1 inline blob'ы остались в event log. Two-phase upload pattern и payload-as-reference — реализованы корректно. |
| 18 — Polish | Не аудируется | Не критично для production-safety. |

---

## Приоритизация по риску (для планирования фиксов)

**Сначала (production-блокеры если включается async или REST clients нагружены):**

1. C1 + C2 (read-your-writes end-to-end + sync fallback drain).
2. C5 (Temporal workflowId idempotency) — двойные платежи на retry.
3. C3 (PartitionManager full-scan) — OOM/lock при scale.
4. H5 (outbox DLQ) — отравленная строка стопит всё.
5. H6 (time-travel correction edge) — compliance/audit corruption.

**Потом (defense-in-depth и архитектурная чистота):**

6. C4 (CRDT type-level enforcement).
7. H1 (phpstan rule wiring) + L2 (overlap decision).
8. H2 (saga compensation tracker) + L1 (phpstan severity).
9. H3 (Phase 15 snapshot ops cron).
10. H4 (GDPR erasure tool).
11. H7 (StoredEventHydrator domain shim → upcaster).

**Operational hygiene:**

12. M1, M2, M6, M9, M10 — race / lease / cleanup / blob-destruction leaks.
13. M3, M4, M5, M7, M8, M11 — отдельные архитектурные пробелы.
14. M12, M13 — test coverage и activity-context enforcement.
15. L1–L6 — docs, dead code, provisional thresholds, stale package, partial-rollback risk.

---

## Что НЕ покрыто этим аудитом (явные ограничения)

- **CRDT blob storage в S3** (§17.4) — проверено: payload-as-reference и two-phase upload реализованы корректно; cold-storage retention имеет issue (M10). См. также C4 про type-level enforcement.
- **Filament UI panels** для audit (§13.4, §13.5) — out of scope этого аудита (UI слой). Сервис-слой проверен.
- **Performance budgets** (§2.13 OpenTelemetry, p99 latency) — не валидированы empirically, только структурно.
- **Tests coverage** для critical paths — не проверено полноты, только наличие ключевых файлов.
- **Composer autoload sanity** для всех новых пакетов в `pkg/php/photon-foundation/photon/` — не verify'ил что `composer dump-autoload` чист, `phpstan analyse` зелёный, миграции реверсируемы.

Перед фиксами этих критичных пробелов рекомендуется отдельный прогон проектных тестов (см. CLAUDE.md): `vendor/bin/phpstan analyse --memory-limit=2G` и `php artisan test --compact` в demo-laravel.
