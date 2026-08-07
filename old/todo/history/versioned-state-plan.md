# Photon — versioned state: план реализации (v1)

Это план-версия [versioned-state.md](versioned-state.md). Дизайн-док отвечает на
«что и почему», этот документ — на «в каком порядке делать». Без сроков, без
делений на «сейчас/потом» — просто последовательность от первого коммита до
полной системы.

Связанные документы:
- [versioned-state.md](versioned-state.md) — дизайн-док (источник истины по решениям)
- [Competitiveness.md](Competitiveness.md) — конкурентный обзор
- [photon-state-refactor.md](photon-state-refactor.md) — рефакторинг state-machine

Каждая фаза имеет:
- **Цель** — что должно работать после
- **Предусловия** — что должно быть готово до
- **Шаги** — конкретные задачи
- **Done** — критерий завершения

---

## Scope этого документа: v1

**Зафиксированные архитектурные решения для v1:**
- **Temporal.io используется со 100% уверенностью** для всех saga / process
  manager / scheduled flow. Никаких in-process saga manager'ов как
  альтернативы. Temporal infra поднимается в фазе 2.
- **Multi-tenancy НЕ в v1**. v1 — single-tenant per Laravel install.
  Никаких `tenant_id` колонок в миграциях, никаких cross-tenant lint-правил,
  никакой выделенной cross-tenant test-suite.
- **v2 (отдельный план, будет позже)** добавит multi-tenancy через
  `stancl/tenancy` со schema-per-tenant. Изоляция через БД-схемы означает
  что доп. колонок в миграциях v1 не потребуется при upgrade — все данные
  v1 живут в `public` схеме, новые tenant'ы получают свои схемы.

В чек-листе и тексте плана пункты явно помечены `[v1]` или `[v2]` где
имеет значение.

---

## Фаза 1. Решения до кода

**Цель**: зафиксировать архитектурные развилки, чтобы следующие фазы не
переделывали друг друга. Это **самая дорогая фаза для ошибок** — большинство
этих решений нельзя поменять после релиза без переписывания.

**Шаги:**

### 1.1 Aggregate boundaries (deep dive)

Самое важное архитектурное решение. Ошибки границ — главный источник боли в ES,
менять потом дорого. Не один пункт, а отдельная сессия проектирования:

- **Что попадает в один aggregate** — какие инварианты должны держаться
  атомарно. Профиль + страницы — один aggregate? Или каждая страница отдельно?
  Site + locale config — вместе или раздельно? Cart содержит cart_items как
  child entities или каждый item отдельный aggregate?
- **Что точно разные aggregate'ы** — границы консистентности.
  Customer ≠ Order, Product ≠ Inventory (разные lifecycle), Page ≠ Profile.
- **Какие инварианты не пересекают границу** — например, «order_total = sum
  of items» — внутри одного aggregate. «Inventory after order» — между
  aggregate'ами, через события, eventual consistency.
- **Связи aggregate'ов** — через `references` (фаза 5) или через события
  (saga, фаза 10).
- **Семья Profile/Page/Site** — критическая зона неочевидности. Site владеет
  локалями, профиль владеет workspace'ом, страницы внутри workspace'а. Где
  границы — решить явно.
- **Document content vs metadata** — для CRDT-редактируемых документов
  (фаза 17) рассмотреть разделение: `Document` aggregate (metadata,
  publish state, references) и `DocumentBody` aggregate (CRDT-content,
  обновления через Yjs). См. 17.X — без раздельных aggregate'ов
  optimistic concurrency будет конфликтовать на каждом keystroke'е.

Документ: ADR на каждый aggregate с явным `aggregate_type`, перечнем events,
инвариантов, связей.

### 1.2 Tenant model — single-tenant в v1

**Решение зафиксировано: single-tenant per Laravel install для v1.**

- Никаких `tenant_id` колонок в миграциях v1
- Никаких `tenant_id` полей на событиях
- Никаких lint-правил на tenant фильтрацию
- Никаких cross-tenant test suite

**v2** добавит multi-tenancy через `stancl/tenancy` со schema-per-tenant
(каждый tenant — отдельная схема Postgres, изоляция на уровне БД).
Поскольку каждая схема — самостоятельная копия тех же таблиц, **колонки
менять не придётся**. Текущие миграции v1 будут run'иться для каждой новой
tenant-схемы.

**Releases × multi-tenant ограничение** в v2: релиз скоупится в одном
tenant'е (внутри его схемы это и так так). Cross-tenant releases —
отдельный механизм если потребуется.

### 1.3 Event store package

Собственный код / `spatie/laravel-event-sourcing` / `hirethunk/verbs` /
гибрид. От пакета зависит API команд, projector'ов, миграционных хуков.

**Заметка**: какой бы пакет ни выбран — нужна надёжная интеграция с
Temporal'ом через PHP SDK (см. 1.4). Если пакет жёстко привязан к Laravel
queue'ам и не даёт гибкости — это стоп-фактор.

### 1.4 Saga orchestrator — Temporal.io 100% решено

**Решение зафиксировано: Temporal.io для всех saga / process manager /
scheduled flow.**

- Temporal cluster (self-hosted или Cloud) поднимается в фазе 2
- PHP SDK через Roadrunner
- Workflows как PHP-методы с native async/await семантикой
- Retries, timers, signals, compensation — natively
- **Никаких in-process saga manager'ов** как альтернативы. Все саги —
  Temporal workflows.
- Scheduled releases (8.10) — Temporal timer (фаза 8 предполагает что
  Temporal уже поднят в фазе 2)

Это убирает целый класс проблем с расхождением подходов между фазами.

### 1.5 GDPR / crypto-shredding strategy

Event log immutable, право на забвение никто не отменял. Стандарт:
- **Encrypt PII в payload'е** персональным ключом субъекта
- **Delete key** при erasure-запросе → данные становятся нерасшифровываемыми
- **Список PII-полей** определяется заранее на уровне dictionary

Решения:
- Какие aggregate'ы содержат PII (Customer, User, Order.shipping_address, ...)
- Где живут ключи (отдельный keyvault: HashiCorp Vault / AWS KMS / БД с
  отдельной защитой)
- Как метятся PII-поля в событиях (соглашение об именовании или явный
  `pii_fields` массив на event class)
- Что происходит с indexed-полями projection при shredding (NULL или
  хешируем)

**Если есть европейские пользователи — это блокер, не «потом добавим»**.

### 1.6 File / blob storage strategy

Filament работает с медиа, документы, превью. Бинарь в event payload не
кладётся.

Паттерн **two-phase upload** через Temporal saga (см. 10.7):
1. Клиент upload'ит файл в staging bucket → получает temporary URL
2. Команда дёргается с temporary URL → команда валидирует
3. Saga ловит `EntityCreated` → копирует в permanent → эмитит
   `FileFinalized`
4. Если команда зафейлила — saga получает `EntityCreationFailed` →
   cleanup staging

Решения:
- Storage backend (S3 / R2 / local в dev / minio)
- Permanent URL pattern (signed / unsigned / CDN-prefixed)
- Версионирование файлов (immutable URL per version или mutable с history)
- Cleanup orphans (staging bucket TTL + projector tracking)

### 1.7 Causation / correlation / command IDs

Стандартная триада в production ES:
- `command_id` — какая команда породила событие
- `causation_id` — какое событие вызвало эту команду (для chain'ов)
- `correlation_id` — общий ID на весь request/workflow

Без этого debugging распределённых сценариев — археология. **Дёшево добавить
сейчас, дорого ретрофитить позже.**

Решение: добавляем эти три поля в `metadata` каждого события на уровне
foundation. Convention: HTTP middleware генерит `correlation_id` на request,
все команды/события в request несут этот ID. Temporal workflow inherit
correlation_id от родительской команды.

### 1.8 Aggregate ID и version strategy

- **Aggregate ID** — UUID v7 (sortable by creation) или ULID. Для ES проще
  чем v4 (естественный sort, индексы эффективнее).
- **Aggregate version** — монотонный counter per aggregate (1, 2, 3, ...).
  **Используется для optimistic concurrency**, не event_id (event_id хрупче,
  любое system event ломает форму у пользователя без реального конфликта).
- **Decision: какие события не инкрементируют aggregate_version для
  concurrency-целей**:
  - **Correction events** (см. 2.7) — НЕ инкрементируют, чтобы юзеры не
    получали ConcurrencyException на правках которые их не касались
  - **CRDT-content updates** (см. 1.1, 17.X) — separate aggregate body,
    отдельный version counter (или bypass)
  - **System-emitted events** (например from saga health checks) —
    маркер `internal: true`, отдельный counter

Это зафиксировано чтобы при добавлении новых типов событий не возникало
неочевидных ConcurrencyException у пользователей.

### 1.9 First vertical для пилота

**Publication** — best candidate. Real lifecycle (created → drafted →
published → archived → restored), нет existing legacy-кода, нет миграции,
проверяет полный цикл event-sourcing'а на типичной content-сущности.

Settings — **плохой пилот**: синглтон без жизненного цикла, история мало
кому нужна, не проверяет интересные паттерны (drafts, releases, restore).
Settings будет легко мигрирован после Publication.

### 1.10 Стратегия для существующего Profile DAG

Мигрировать в event log / оставить legacy и постепенно вытеснять / wrapping
в event-sourced facade. Решение принимается **сейчас**, исполняется в
фазе 12.

### 1.11 Cross-aggregate read strategy (convention)

Когда query охватывает несколько aggregate'ов («posts автора со статусом
published» или «items в release X») — какой паттерн по default'у:
- **JOIN в query handler** — нормальные Eloquent relationships между
  projection-таблицами. Подходит для редких запросов, понятно, дёшево.
- **Denormalized projection** — отдельная таблица аккумулирует поля из
  нескольких aggregate'ов через композицию projector'ов. Подходит для
  hot-path запросов, дашбордов, отчётов.

Convention: дефолт JOIN, переход на denormalized когда запрос становится
hot path по метрикам. Без явного правила разработчики будут импровизировать
по-разному.

**Done:** ADR (Architecture Decision Record) на каждое решение, в репо.

---

## Фаза 2. Foundation infrastructure (CQRS core)

**Цель**: event store + command bus + projector framework + Temporal +
observability + test framework + **критические foundation-паттерны**
работают, но без бизнес-логики. Готов фундамент для CQRS.

**Предусловия:** Фаза 1.

**Шаги:**

### 2.1 Event store

Миграция `photon_events`:
- `event_id` (UUID v7)
- `aggregate_type`, `aggregate_id`
- `aggregate_version` (counter, для optimistic concurrency, см. 1.8 правила
  про non-incrementing events)
- `event_type`, `schema_version`
- `payload` (jsonb), `metadata` (jsonb с command_id / causation_id /
  correlation_id / actor / is_internal / corrects_event_id)
- `parent_event_id`, `release_id`, `operation_id`
- `effective_at`, `recorded_at`
- + индексы

(Без `tenant_id` — см. 1.2.)

### 2.2 Базовые классы

- `Event` (immutable, JSON serialization, schema_version)
- `Command` (immutable, target aggregate, expected_aggregate_version)
- `Aggregate` (state, apply method, version counter)
- `CorrectionEvent` базовый класс (см. 2.7) — implements
  `DoesNotIncrementAggregateVersion`
- `InternalEvent` marker — events эмиченные системой (health checks,
  background processes)

### 2.3 EventStore сервис

`append(Event $event, int $expectedVersion)` — атомарный insert с проверкой
optimistic concurrency. Знает правила из 1.8: какие event types НЕ
инкрементируют version. `loadStream($aggregateType, $aggregateId)` — все
события с upcaster'ами (см. 2.6). `loadByRelease`, `loadByOperation`,
`loadByCorrelation`.

### 2.4 CommandBus

`dispatch(Command $command)` с резолвом handler'а через container,
транзакционностью, эмитом событий, проверкой `expected_aggregate_version`.
Падает с `ConcurrencyException` если версия двинулась.

### 2.5 Projector framework

- Базовый класс `Projector` с `on(Event $event)` методами
- Регистрация в реестре, диспатч по event_type
- Sync проектор (фаза 16 добавит async)
- Idempotency-помощники (на случай replay)
- **`ReplayContext` flag** — projector знает «я в replay-режиме» (см. 2.10)

### 2.6 Upcaster registry — с самого начала

**Перенесено из фазы 11**. События в production эмитятся с фазы 6, до
фазы 11 — четыре фазы разработки, schema events точно изменится.

- `Upcaster` интерфейс — `upcast(array $payload, int $fromVersion): array`
- `UpcasterRegistry` — регистрация по `(event_type, version_pair)`
- Интеграция в `EventStore::loadStream` — события на лету проходят через
  upcaster chain до текущей schema_version
- Базовый тест-helper для проверки upcaster'ов
- Convention: документация «как изменить schema события» с дня 1

### 2.7 Correction events pattern

Событие может быть записано с ошибкой (баг в команде, мусор от внешней
системы). Event log immutable — поправить нельзя, перезаписать нельзя.

Pattern:
- **CorrectionEvent** базовый класс — событие явно ссылается на ошибочное
  через `metadata.corrects_event_id`
- Convention `<X>Corrected` для семантики «то что было записано — было
  неправильно, вот правильное»
- Альтернатива для удаления: tombstone event + replacement event

**Decision: correction events НЕ инкрементируют aggregate_version для
optimistic concurrency** (см. 1.8). Иначе пользователь, открывший форму
с version=5, получит ConcurrencyException когда кто-то внесёт correction
(stalo version=6) — конфликт «я ничего не менял, почему ошибка». Это
silent UX bug.

UI (фаза 13.3) показывает correction отдельно с визуальной связью к
исправляемому. **Snapshot invalidation при correction** — см. 2.8.

### 2.8 Snapshot infrastructure (skeleton, не scheduling)

**Перенесено из фазы 15**. Aggregate с 500+ событиями появится при
импорте legacy в фазе 12 и при bulk operations в фазе 9.

- Миграция `aggregate_snapshots` (aggregate_type, aggregate_id,
  at_aggregate_version, payload, schema_version, created_at,
  invalidated_at)
- API `EventStore::loadStreamFromSnapshot()` — replay начинается с ближайшего
  snapshot'а
- Lazy creation: при загрузке aggregate если событий > N с последнего
  snapshot'а — создать snapshot
- **Snapshot invalidation при correction events**: когда эмитится
  CorrectionEvent с `corrects_event_id = X`, все snapshot'ы того же
  aggregate'а с `at_aggregate_version >= X` маркируются
  `invalidated_at = now()`. EventStore::loadStreamFromSnapshot игнорирует
  invalidated snapshot'ы, fall back на более ранний (или с нуля).
- **Без cron'а и cleanup'а** — это в фазе 15 как операционный слой

### 2.9 ProjectorContext + ReadOnlyProjection trait

- Singleton с флагами `isApplying()` и `isReplaying()` (см. 2.10)
- Trait переопределяет `save()`, `delete()`, `forceDelete()`,
  `forceSave()` — бросает `ProjectionWriteForbiddenException` вне контекста
  projector'а

**Honest note**: custom phpstan-правило с учётом наследования, трейтов и
контекста — это **реальная работа на несколько дней**, не «одна строчка в
config'е». Альтернативы для старта: code review + runtime guard через trait
(всегда есть), phpstan-правило добавляется позже как defense-in-depth.

### 2.10 ReplayContext + saga replay safety helpers

**Перенесено из фазы 10/11** для предотвращения тихого бага при blue-green
rebuild.

- `ReplayContext::isReplaying()` — глобальный флаг во время replay
- `ReplayContext::startReplay()` / `stopReplay()` обёрнуты в **обязательный
  try/finally** в EventStore replay code:
  ```php
  ReplayContext::startReplay();
  try {
      // ... replay logic ...
  } finally {
      ReplayContext::stopReplay();  // ВСЕГДА сбрасывается
  }
  ```
  Если projector бросает exception во время replay — флаг не остаётся
  «висящим» true. Без этого следующие реальные команды silent-skip'нут
  side effects.
- `Projector` базовый класс читает флаг
- `Saga` базовый класс (фаза 10) обязан проверять `isReplaying()` перед
  любым side effect (email, payment, webhook). При replay — only state
  rebuild, никаких external calls
- Тест-helper: `assertNoSideEffectsDuringReplay`
- **Regression test**: умышленно бросить exception в projector'е во время
  replay, проверить что после flag = false

### 2.11 PII encryption helper

- `EncryptedField` value object для пометки PII в event payload
- Key store сервис (`PiiKeyStore`) — get/create/destroy ключей по
  subject_id
- Encryption/decryption на serialize/deserialize event payload
- Convention: events с PII декларируют `getPiiSubjects()` для маршрутизации
  ключей

### 2.12 Causation / correlation infrastructure

- HTTP middleware `EnsureCorrelationId` — генерит на request
- `CommandBus` автоматически проставляет `command_id`, `causation_id` (из
  предыдущего event'а в chain'е), `correlation_id` (из request scope)
- Temporal workflow context inherit'ит correlation_id из parent command
- `EventStreamLogger` — выводит chain причинности в логи

### 2.13 Metrics / tracing infrastructure

OpenTelemetry интеграция **с дня 0**, не «когда упрёмся». Без этого
performance budget — пожелание, не контроль:
- Span на каждом dispatch команды
- Span на проекции каждого event'а
- Counter событий per aggregate_type
- Histogram латентностей writes/reads
- Lag-метрика для async projections (фаза 16)
- Temporal workflow latencies

Backend: Tempo / Jaeger / Honeycomb / DataDog (по выбору команды).

### 2.14 Temporal infrastructure

Раз решение зафиксировано (1.4) — **Temporal поднимается в foundation**.

- Temporal cluster (self-hosted Docker compose в dev, prod-кластер в проде)
- PHP SDK через Roadrunner setup
- `WorkflowClient` сервис в Laravel container
- Базовый класс `PhotonWorkflow` с интеграцией в EventStore (workflow
  читает/пишет events через тот же CommandBus)
- Базовый класс `PhotonActivity`
- Worker setup (одна команда `php artisan photon:temporal:worker`)
- Health check + reconnect logic
- Тест-helpers: Temporal SDK test framework для time-travel и mocked
  activities

**Correlation propagation contract** (важная деталь — без неё correlation
chains в audit UI 13.7 будут с дырами):

- `PhotonWorkflow` имеет **обязательный first parameter**
  `WorkflowContext` (correlation_id, command_id, parent_event_id, actor).
  Без него workflow не запускается — validation в
  `WorkflowClient::start()`.
- Параллельно — **Temporal search attributes** на каждом workflow:
  `correlation_id`, `command_id`. Это позволяет фильтровать workflows в
  Temporal Web UI и API по correlation, искать «все workflows одного
  request'а».
- Activities внутри workflow получают context через
  `WorkflowContext::current()` helper.
- Любой dispatch команды из activity автоматически прокидывает
  `correlation_id` и cause-chain (events из workflow помечаются
  `causation_id = workflow.last_event_id`).
- Lint-правило: `PhotonWorkflow` без `WorkflowContext` first parameter —
  compile-error. Activity делающая `dispatch` без
  `WorkflowContext::current()` — warning.

### 2.15 Test framework для ES

Полноценная инфраструктура:
- `AggregateTestCase` — Given (events) / When (command) / Then (events)
- `ProjectionTestCase` — apply events, assert projection state
- `ReplayTestCase` — replay all events, assert idempotency
- `UpcasterTestCase` — old payload + version → new payload
- `CorrectionTestCase` — verify correction chain
- `WorkflowTestCase` — Temporal workflow тесты с mocked activities и
  time-travel
- Helpers для time-mock'а (`effective_at`, `recorded_at` контролируется в
  тестах)
- Fixture builders для синтетических event-stream'ов

### 2.16 Foundation tests

- Append → load цепочка
- Optimistic concurrency conflict
- **Correction event НЕ вызывает ConcurrencyException у параллельной формы**
- Causation chain корректно построен
- Upcaster chain (v1 → v2 → v3)
- Snapshot lazy creation, replay from snapshot, invalidation при correction
- ReplayContext: projector видит флаг, saga не fire'ит side effects
- **ReplayContext восстанавливается после exception в projector** (regression)
- CorrectionEvent: chain видна через audit query
- PII encryption: encrypt → store → load → decrypt; destroy key →
  decryption fails
- ReadOnlyProjection guard работает
- Temporal workflow: запускается, retry'ит, compensation работает

**Done:** Можно дёрнуть `$bus->dispatch(new TestCommand(...))`, увидеть
событие в `photon_events` с causation/correlation/command IDs, projection
обновлена, метрики в Tempo/Jaeger, прямая запись в projection падает.
Upcaster'ы, snapshot'ы, correction events, replay-safe context, Temporal —
всё работает.

---

## Фаза 3. Filament адаптер (базовый)

**Цель**: любой Filament resource на event-sourced проекции работает через
command bus, не напрямую. Покрывает 80% случаев.

**Предусловия:** Фаза 2.

**Шаги:**

### 3.1 EventSourcedResource базовый класс

Abstract methods `commandForCreate`, `commandForUpdate`, `commandForDelete`.

### 3.2 DispatchesEventSourcedMutations trait

Для Pages — переопределяет `handleRecordCreation`, `handleRecordUpdate`,
`handleRecordDeletion`.

### 3.3 actorFromAuth helper

Стандартизованный actor (id, type, label) из `auth()->user()`.

### 3.4 Expected aggregate version persistence (silent trap fix)

Скрытое поле `expected_aggregate_version` в форме **недостаточно** —
Filament при работе с relation managers и tabs делает отдельные page
loads, поле может незаметно перезаписаться актуальной версией, потеряв
способность детектировать конфликт.

Pattern:
- `EventSourcedFormState` сервис хранит `expected_aggregate_version` в
  Livewire component state (не только в hidden field)
- При первой загрузке формы — фиксируется версия
- При навигации между tabs / relation managers — версия НЕ обновляется
  автоматически
- Только explicit user action «Refresh» или «Discard changes»
  перезагружает версию

Тест: открыть форму, переключить tab, вернуться, сохранить — версия
должна остаться оригинальная (не latest).

### 3.5 Базовая конвенция Custom Action

Обёртка `dispatchCommand` через adapter.

### 3.6 Lint-правило / phpstan

Запрет на `Model::update()`, `Model::create()`, `->save()` в
`app/Filament/**` (кроме базовых классов и тестов). См. honest note в 2.9.

### 3.7 Минимальный code generator

Простая artisan-команда `photon:make:aggregate <Name>` — создаёт скелет:
projection-модель, события Created/Updated/Deleted, command, handler,
projector, миграцию, базовый Filament Resource.

Это **минимальная версия** для предотвращения boilerplate расхождений
между ранними aggregate'ами. Полный generator с тестами/upcaster
templates/saga playbook — фаза 18.

### 3.8 Документация для разработчиков

Конвенции, что можно/нельзя в Filament.

**Done:** Тестовый Filament Resource на dummy-aggregate'е из фазы 2 —
create / edit / delete работают. Прямая запись в Filament коде падает на
runtime guard'е. Generator создаёт скелет в одну команду.

---

## Фаза 4. Filament dirty corners

**Цель**: покрыть нетривиальные места Filament'а где наивный адаптер
ломается. Это не «один пункт в фазе 3», это серьёзная работа.

**Предусловия:** Фаза 3.

**Шаги:**

### 4.1 RelationManager интеграция

`EventSourcedRelationManager` базовый класс. Для каждого relationship
определяется отдельная команда. Вложенные create/edit/delete внутри
parent-формы дёргают свои командные пути.

**Concurrency через relation manager** — `expected_aggregate_version` от
parent'а должен сохраняться при операциях в relation manager, не
обновляться (см. 3.4).

### 4.2 Repeater и nested forms

Repeater (`Forms\Components\Repeater`) — UI собирает массив, при сохранении
adapter генерирует серию команд для child entities либо одну команду с
массивом child payload'ов. Решить конвенцию: child как value-object внутри
parent aggregate vs child как отдельный aggregate.

### 4.3 File uploads

Two-phase upload по 1.6 через Temporal saga (10.7):
- Filament `FileUpload` компонент пишет в staging bucket
- На submit формы: команда несёт staging URL, обработчик копирует в
  permanent, эмитит событие с permanent URL
- Если команда фейлит — saga получает FailedEvent → cleanup staging
- UI feedback: лоадер, ошибки upload отдельно от ошибок команды

### 4.4 Bulk actions с partial failures

Bulk command может частично выполниться (50 из 100 продуктов обработаны,
51-й упал). Решения:
- All-or-nothing: транзакция, любой fail → rollback
- Best-effort: каждый item — отдельное событие с `operation_id`, fail'ы
  логируются отдельно, UI показывает summary
- Resumable: сохраняем progress, можно продолжить с места fail'а

Convention per command kind, не глобально.

### 4.5 Confirmation modals → command parameters

Filament action confirmation (`requiresConfirmation()`) собирает доп.
параметры (reason, mode, options) — adapter маппит их в command поля.

### 4.6 Validation на разных уровнях

- Filament rules — UX feedback быстро
- Command handler — бизнес-инварианты
- Aggregate apply — последняя защита (invariants нельзя нарушить)

Shared validator-объект, оба верхних слоя дёргают одни правила.

### 4.7 Inline edit в таблицах

`Tables\Columns\TextColumn::make()->editable()` — perfectly запрещено по
default'у. Если нужно — отдельная мини-команда per column через action
adapter.

### 4.8 Конфликты с экосистемой

Audit плагинов перед использованием:
- Spatie ActivityLog — не нужен (event log это и есть audit)
- Revision/version плагины — не нужны (events это и есть revisions)
- Soft delete trait — не использовать (deleted_at заполняется projector'ом)
- MediaLibrary — обернуть в two-phase upload через saga
- Tags / Taxonomy — через команды
- Permission плагины — через команды

**Done:** Реальный Filament Resource с repeater'ом, file upload'ом,
relation manager'ом, bulk action'ом, custom action'ом — все работают
через command bus, ни одного прямого write'а. Concurrency state
корректно сохраняется при навигации.

---

## Фаза 5. References как первоклассные сущности

**Цель**: любая cross-aggregate ссылка несёт `binding_kind` (live /
pinned_revision / pinned_time / sample). Это разблокирует demo mode, time-
travel, dangling refs.

**Предусловия:** Фаза 2.

**Шаги:**

5.1 Миграция `references` таблицы (source/target aggregate, binding_kind,
pinned_aggregate_version, pinned_time, metadata).

5.2 Domain модель `Reference` + value-object `Binding`.

5.3 `ReferenceResolver` сервис:
- `live` → текущая projection
- `pinned_revision` → fold events до `pinned_aggregate_version`
- `pinned_time` → fold events с `effective_at <= pinned_time`
- `sample` → sample data из манифеста (для demo mode)

5.4 События `ReferenceCreated`, `ReferenceUpdated`, `ReferenceRemoved` — сами
references тоже event-sourced.

5.5 Generic `Reference<TargetType>` или phpdoc-аналог для типобезопасности.

5.6 Тесты resolver'а на каждый binding_kind, включая edge case'ы (deleted
target, pinned до создания, dangling ref).

**Done:** Можно в коде попросить «возьми такой-то product как он был во
вторник» через ReferenceResolver, получить корректный state.

---

## Фаза 6. Первая вертикаль end-to-end (Publication)

**Цель**: Publication полностью работает: command → event → projection →
Filament UI → revision history → drafts → corrections. Это пилот,
доказывающий полный цикл на сущности с реальным lifecycle'ом.

**Предусловия:** Фазы 2, 3, 4, 5.

**Шаги:**

6.1 Миграция `publications` projection-таблицы (id, slug, title, content,
status, current_payload, draft_payload, current_aggregate_version,
**draft_aggregate_version** (int, nullable), **draft_base_event_id**
(uuid, nullable, FK → photon_events.event_id) — снапшот current на момент
DraftStarted, нужен для 3-way merge в 8.5.1, **draft_stale_since**
(timestamp, nullable) — выставляется при `DraftMarkedStale`,
schema_version, created_at, updated_at, archived_at).

Это **базовый набор колонок для любого aggregate с drafts** — будет
повторяться в миграциях из фазы 12. Кодоген 3.7 включает их по
умолчанию в скелет.

6.2 Eloquent-модель с `ReadOnlyProjection` trait.

6.3 События для life-cycle: `PublicationCreated`, `PublicationDraftSaved`,
`PublicationPublished`, `PublicationArchived`, `PublicationRestored`,
`PublicationCorrected` (correction event для исправлений, НЕ инкрементирует
version).

6.4 Commands + handlers с бизнес-валидацией, optimistic concurrency через
`expected_aggregate_version`.

6.5 Projector'ы — sync, в той же транзакции что append события. Корректно
обрабатывают correction events (показывают актуальное состояние, не
ошибочное). Snapshot'ы invalidated при correction (2.8).

6.6 Filament Resource через `EventSourcedResource`:
- Form с табами «Published / Draft»
- `EventSourcedFormState` сохраняет `expected_aggregate_version` при
  навигации между tabs (см. 3.4)
- Custom action `Publish Draft`
- Custom action `Discard Draft`
- Custom action `Archive` / `Restore`
- Custom action `Correct...` для исправлений с reason

6.7 Conflict UX — при `ConcurrencyException` Notification «конфликт,
перезагрузите запись», форма не теряет введённое. **Diff-info** в
notification: «другой пользователь изменил поля X, Y» (через сравнение
текущего payload vs payload на момент expected_version).

6.8 Filament UI для revision history — таб из `photon_events`
отфильтрованных по aggregate_id, restore action диспатчит
`RestoreFromRevision` команду. **Correction events** отображаются с
визуальной связью к исправленному событию.

6.9 Restore команда — читает payload старого события, эмитит новое
`PublicationUpdated` с `metadata.restored_from = old_event_id`.

6.10 Полный e2e тест: create → edit draft → save → publish → edit →
revision history → restore → archive → restore → correction → verify
projection. Concurrency test: два пользователя, один правит, другой делает
correction — второй НЕ получает ConcurrencyException.

**Done:** Publication работает end-to-end. Concurrency корректно
обрабатывается при tab navigation. Correction events не выбивают
параллельных пользователей.

---

## Фаза 7. Cross-aggregate read patterns

**Цель**: установить паттерны для query'ев через несколько aggregate'ов
до того как они начнут плодиться по проекту.

**Предусловия:** Фаза 6.

**Шаги:**

### 7.1 JOIN-pattern (default)

- Eloquent relationships между projection-моделями (HasMany, BelongsTo,
  BelongsToMany)
- Query handlers используют builder с JOIN'ами
- Подходит для: редкие запросы, low-volume admin queries, ad-hoc reporting

### 7.2 Denormalized projection pattern

Для hot-path и сложных запросов:
- Отдельная таблица `<query_name>_projection` (например,
  `product_with_category`, `order_with_customer`)
- Composite projector подписан на события **двух или больше** aggregate'ов
  (`ProductCreated`, `CategoryRenamed`, ...)
- При изменении одного из aggregate'ов — обновление denormalized строки
- Чтение — простой SELECT без JOIN'ов

### 7.3 Composite projector framework

- `CompositeProjector` базовый класс — подписывается на события нескольких
  типов
- Helpers для resolution «какие denormalized rows затронуты этим событием»
- Idempotency и replay-safety (см. 2.10) обязательны
- Tests: применить события из 2 aggregate'ов в разном порядке, projection
  одинаковая

### 7.4 Convention для команды

- Дефолт — JOIN
- Переход на denormalized когда:
  - Query попадает в hot path по метрикам (2.13)
  - Query усложняется до 4+ JOIN'ов
  - Дашборд / отчёт со сложной агрегацией
- Решение фиксируется в ADR per query

### 7.5 Sample denormalized projection (учебный)

Реальный пример на пилотной вертикали — например `publication_summary`
(publication + author + category + tags) — для демонстрации паттерна
команде.

### 7.6 Sample: release contents projection (для фазы 8)

**Конкретный учебный пример release-query**: «все items в release X».
Это classic cross-aggregate read через `release_id`:
- Denormalized projection `release_contents` (release_id, aggregate_type,
  aggregate_id, summary)
- ReleaseAwareProjector (фаза 8) подписан на events с `release_id != null`
  → upsert строка в `release_contents`
- При publish/cancel release → cleanup строк
- Чтение для UI «release X содержит» — простой SELECT по release_id

Без этого примера фаза 8 изобретёт паттерн заново.

**Done:** Паттерны cross-aggregate reads документированы и применены.
Команда не импровизирует.

---

## Фаза 8. Releases

**Цель**: атомарный publish группы изменений через несколько aggregate'ов.
Sanity Releases на photon.

**Предусловия:** Фазы 6, 7.

**Шаги:**

8.1 Миграции `releases`, `release_dependencies`, `release_contents` (см.
7.6).

8.2 Release как aggregate — события `ReleaseCreated`, `ReleaseRenamed`,
`ReleaseScheduled`, `ReleaseCancelled`, `ReleasePublished`.

8.3 Поддержка `release_id` в любых событиях aggregate'ов — события c
`release_id != null` **не применяются к main projection** до публикации
релиза.

8.4 Projection-таблицы расширяются:
- `release_payload` (jsonb, nullable) — preview-state
- `release_aggregate_version` (int, nullable) — отдельный counter для
  изменений в контексте release'а

### 8.5 Versioning + concurrency design (silent trap fix)

**Проблема**: у projection три слоя state (current / draft / release) —
если использовать один aggregate_version для всех, любое publish release
выбивает параллельных пользователей с ConcurrencyException на их draft'ах
которые их не касались.

**Decision**: раздельные version counters в **выделенных
структурах вместо JSON map в projection** (JSON map — тихая бомба:
aggregate в двух параллельных releases, конкурентные обновления самого
JSON, optimistic concurrency на самой колонке):

- `current_aggregate_version` — колонка на projection, инкрементируется
  при apply event'а в main projection
- `draft_aggregate_version` — колонка на projection, инкрементируется
  при DraftSaved
- **Отдельная таблица `release_aggregate_versions`** (release_id,
  aggregate_type, aggregate_id, version) — counter per (release,
  aggregate). Индексирована, FK constraints, обновляется
  ReleaseAwareProjector'ом. Поддерживает aggregate в нескольких
  parallel releases без conflicts'ов (отдельные строки, отдельные
  optimistic concurrency).

Optimistic concurrency проверяет **тот counter** который соответствует
контексту редактирования:
- Draft tab → `draft_aggregate_version`
- Release editor → row из `release_aggregate_versions`
- Current → `current_aggregate_version`

UI показывает корректную версию в hidden field на основе текущего
контекста.

### 8.5.1 Stale draft после release publish — concrete strategy

**Проблема (не open question, а вопрос корректности данных)**:
пользователь A редактирует draft (draft_version=3), release публикует
другую версию того же aggregate (current_version=7). Draft теперь основан
на устаревших данных — поля которые draft не трогал, могли измениться.
При Publish Draft что происходит — draft перезаписывает изменения из
release?

**Decision**: hybrid-стратегия mark-then-rebase:

1. **Mark stale при release publish.** ReleasePublisher обходит все
   active draft'ы тех же aggregate'ов и эмитит `DraftMarkedStale` event
   с reference на release. Projection обновляет `draft_stale_since` поле.

2. **При Publish Draft — auto-detect конфликт по полям**:
   - Track какие поля draft модифицировал (через `DraftSaved.payload`
     diff vs `current_payload` на момент DraftStarted — сохраняется в
     `draft_base_event_id` ссылке)
   - Сравнить с полями которые release изменил (через события c
     `release_id = R`, payload diff)
   - **Disjoint** (нет пересечений по полям) → auto-rebase: Publish
     Draft применяется к актуальному current_payload, конфликта нет,
     эмитится `DraftRebased` (auto)
   - **Conflict** (есть пересечения) → UI показывает 3-way merge:
     base / current (что в проде) / your draft. Пользователь резолвит
     поля вручную. Эмитит `DraftConflictResolved` с резолюцией.

3. **При открытии stale draft** — UI показывает баннер «Published state
   changed since you started editing. [View what changed] [Rebase now]
   [Discard]».

4. **«Lock draft» как опциональный strict-режим** — для критичных
   aggregate'ов (например financial settings) включается
   `draft_lock_on_release_conflict = true` per aggregate-type: stale
   draft нельзя publish без explicit manual rebase, даже если поля
   disjoint.

### 8.5.2 События для draft lifecycle

К списку из 8.2 добавляются: `DraftMarkedStale`, `DraftRebased` (auto),
`DraftConflictResolved` (manual). Все три **НЕ инкрементируют
current_aggregate_version** (см. 1.8 правила про non-incrementing events).

Поведение относительно `draft_aggregate_version`:
- `DraftMarkedStale` — **не инкрементирует** (payload draft'а не меняется,
  только маркер stale в projection)
- `DraftRebased` (auto) — **инкрементирует** (draft state переехал на
  новую базу, concurrency-контекст пользователя сдвинулся)
- `DraftConflictResolved` (manual) — **инкрементирует** (draft содержит
  результат merge, новая база)

После rebase/resolve UI обновляет `expected_aggregate_version` в форме —
явный «Refresh draft» action или авто-prompt пользователю.

### 8.5.3 ReleasePublisher: discovery active drafts через registry

ReleasePublisher должен найти все active draft'ы aggregate'ов которых
касается release. Aggregate-типов много (Publications, Products, Pages,
любые из фазы 12), у каждого своя projection-таблица.

**Decision: реестр draft-aware projections** в core foundation:

- `DraftAwareProjectionRegistry` сервис — каждая projection с draft'ами
  регистрирует себя при boot:
  ```php
  $registry->register(
      aggregateType: 'publication',
      table: 'publications',
      pk: 'id',
      draftFields: ['draft_payload', 'draft_aggregate_version', ...],
  );
  ```
- ReleasePublisher итерирует registry, для каждого затронутого
  aggregate'а делает один SELECT (`WHERE id = ? AND draft_payload IS NOT
  NULL`) → если есть active draft → emit `DraftMarkedStale`
- Кодоген 3.7 (full version в 18.5) автоматически добавляет registration
  call в провайдере новой projection, если в скелете включён draft slot
- Lint-правило: projection с колонкой `draft_payload` без registration в
  registry — phpstan warning

Без registry ReleasePublisher hardcode'ит список таблиц, и в фазе 12 при
добавлении нового aggregate'а stale-маркер тихо не срабатывает.

8.6 `ReleasePublisher` сервис — атомарная транзакция:
- foreach event в release: переписать current_payload на projection,
  increment current_aggregate_version
- emit `ReleasePublished` с manifest of touched aggregates
- update release status

8.7 `ReleaseAwareProjector` — при apply event'а с `release_id` пишет в
`release_payload`, инкрементирует `release_aggregate_version`. Также
обновляет `release_contents` projection (см. 7.6).

8.8 Filament Resource для Release — список, форма, кнопка publish, кнопка
cancel, dependencies UI, **«Содержимое release'а»** через
`release_contents` projection.

8.9 Editor preview-mode — UI знает «я в контексте release X», все запросы
read-side берут release_payload вместо current_payload, форма использует
release_aggregate_version.

8.10 Release dependencies — publish release B блокируется если depends_on
A не опубликован.

8.11 Scheduled publishing — release с `scheduled_for` публикуется через
**Temporal workflow** (1.4 — решение зафиксировано). Workflow:
1. Sleep до scheduled_for
2. Validate release still valid (не cancelled, dependencies met)
3. Dispatch PublishRelease command
4. Compensation: если что-то пошло не так — emit ReleasePublishFailed,
   notify

8.12 Тесты: создать release, отредактировать 3 разных aggregate'а в его
контексте, опубликовать атомарно, проверить что main projection не
менялась до publish. **Concurrency test**: пользователь A в draft, release
publish'нут — A не получает ConcurrencyException на draft'е.

**Done:** Юзер может «внести правки в множество разных частей и
единовременно опубликовать всё». Concurrency корректно изолирована между
draft / release / current.

---

## Фаза 9. Operations log + side effect classification

**Цель**: bulk-операции реверсивны атомарно, **с честным разделением** на
state-only (true reversal) и с external side effects (compensating
transactions).

**Предусловия:** Фаза 6.

**Шаги:**

### 9.1 Operations infrastructure

Миграция `operations` (id, kind, status, started_at, completed_at,
parameters, parent_operation_id, reversibility, actor).

`reversibility` — enum: `state_only` / `compensating` / `irreversible`.

### 9.2 Operation как aggregate

События `OperationStarted`, `OperationProgress`, `OperationCompleted`,
`OperationFailed`, `OperationReverted`.

### 9.3 BulkOperationCommand базовый класс

Генерит `operation_id`, эмитит `OperationStarted`, batches sub-commands
внутри, каждый sub-event несёт `operation_id`.

### 9.4 Reversibility classification

Каждая bulk-команда явно объявляет `reversibility`:
- **state_only**: bulk update prices — true reversal через inverse-events
- **compensating**: refunds for orders — нельзя «отменить refund»,
  compensating transaction (charge again, отдельная Temporal saga)
- **irreversible**: emails sent, webhooks fired — undo невозможен; UI
  показывает warning

### 9.5 Inverse-event генерация (для state_only)

Для каждого event'а в операции projector сохраняет inverse в metadata
(либо вычисляет на лету при undo).

### 9.6 Compensating transaction infrastructure

Для `compensating` операций:
- BulkOperation декларирует compensation Temporal workflow (см. фаза 10)
- UI показывает что revert будет «попытка компенсации», не «прямой откат»

### 9.7 OperationReverter сервис

Routing по reversibility:
- `state_only` → append inverse-events с тем же operation_id
- `compensating` → запускает compensation Temporal workflow
- `irreversible` → отказывает с ошибкой «cannot revert»

### 9.8 Filament Resource для Operations

Список, фильтр по kind/status/reversibility, action «Revert» доступен
только для reversible. Warning UI для compensating с подтверждением.

### 9.9 Иерархия операций

`parent_operation_id` для campaigns со sub-операциями. Revert родителя =
revert всех потомков (по их reversibility типу).

### 9.10 Конкретные bulk-операции на пилотной вертикали

Bulk import (state_only), bulk delete (state_only), bulk publish
(state_only), bulk archive (state_only), bulk send notification
(irreversible).

### 9.11 Тесты

Запустить bulk import 100 записей, revert операцию, проверить что все
projection-записи восстановлены. Запустить irreversible операцию,
попытаться revert, получить ошибку.

**Done:** «Откатить каталог после плохого импорта» — одна кнопка для
state_only. Для irreversible — честное «нельзя» с альтернативой
compensation.

---

## Фаза 10. Process managers / Sagas (Temporal)

**Цель**: cross-aggregate workflows работают надёжно — order → inventory →
payment → email — с retries, timeouts, compensation, **и replay-safety**.

**Предусловия:** Фазы 2.14 (Temporal infra) и 9.

**Шаги:**

### 10.1 Saga = Temporal workflow

Решение из 1.4 — все саги это Temporal workflows. Никаких in-process
saga manager'ов.

- `PhotonWorkflow` базовый класс из 2.14
- Workflows подписаны на события (через signal'ы или через polling event
  stream'а)
- Activities выполняют команды через CommandBus
- State automatically persisted Temporal'ом (event sourcing внутри
  Temporal — отдельная история, не путать с photon event store)

### 10.2 Saga registration

Worker регистрирует workflows. Маппинг event_type → workflow start через
event listener, который при определённых events запускает workflow.

### 10.3 Replay-safety (КРИТИЧНО)

Используем `ReplayContext::isReplaying()` из 2.10:
- Saga workflow при start читает `isReplaying()` из контекста event'а,
  который запустил saga
- При replay — workflow либо не запускается (пропускается), либо
  запускается в no-op режиме (only state rebuild)
- Lint-правило: любая saga activity с `external_call()` без проверки —
  compile-error

Без этого первый production blue-green rebuild (фаза 11) разошлёт тысячи
дублирующих email'ов и попытается списать payment'ы повторно.

### 10.4 Compensation pattern

Каждый шаг saga имеет inverse activity:
- `ReserveInventory` ↔ `ReleaseInventory`
- `ChargePayment` ↔ `RefundPayment`
- `SendEmail` ↔ NULL (irreversible)

Saga при failure запускает compensation в обратном порядке завершённых
шагов (Temporal native).

### 10.5 Idempotency

Каждое activity идемпотентно — retry не вызывает дублей. Convention:
detection через event log или Temporal idempotency keys.

### 10.6 Long-running workflows

Pattern: scheduled releases (фаза 8.11), abandoned cart recovery,
multi-step checkout, trial expiration, periodic reports. Все Temporal
workflows.

### 10.7 File uploads two-phase pattern

Upload-saga — Temporal workflow:
1. `FileStaged` event (after upload to staging bucket)
2. Команда дёргается, эмитит `EntityCreated` с staging URL
3. Workflow триггерится, копирует staging → permanent → эмитит
   `FileFinalized`
4. Если EntityCreated откатывается — workflow получает `EntityCreationFailed`
   → cleanup staging

### 10.8 Side effects на edge: emails, webhooks, payments

Все external side effects через Temporal workflows:
- Email — workflow подписан на `OrderPlaced` → отправляет → эмитит
  `EmailSent`
- Payment — workflow ChargePayment с retries и compensation
- Webhooks — workflow с retry policy и dead-letter queue

### 10.9 Saga testing

Temporal test framework — mocked activities, time-travel для timer'ов.
**Replay-safety тесты обязательны**: assertNoSideEffectsDuringReplay для
каждой saga.

### 10.10 Filament Resource для Saga monitoring

Список запущенных workflows, статус, errors, retry count. Embed Temporal
Web UI или собственный обзор поверх API.

**Done:** Order placement workflow проходит через 4-5 шагов с reliable
retries и compensation. Failure on payment откатывает inventory
reservation. Все шаги аудируются через event log. **Replay не вызывает
дублирующих side effects.**

---

## Фаза 11. Schema evolution: high-level + zero-downtime rebuild

**Цель**: schema events можно менять без потери истории и без production
downtime. **Upcaster basics уже в фазе 2** — здесь высокоуровневые паттерны
и operational tooling.

**Предусловия:** Фазы 2 (upcasters, snapshots), 6 (события в проде).

**Шаги:**

### 11.1 Versioned event types (для крупных breaking changes)

Конвенция `<EventName>V2` когда breaking change не покрывается upcaster'ом.

### 11.2 Blue-green projection rebuild (zero-downtime)

Вместо одной команды replay (которая блокирует на часы):

1. Создать **новую projection-таблицу** рядом со старой (`publications_v2`)
2. Backfill через replay всех событий в новую таблицу. **Saga'и
   (Temporal workflows) в этот момент в replay-режиме (см. 10.3) — не
   fire'ят side effects**.
3. **Catch-up loop** — ловит хвост событий пришедших во время backfill,
   применяет к новой таблице
4. Когда лаг < N мс — **atomic swap**: переименование таблиц в одной
   транзакции (или config-flag toggle)
5. Старая таблица остаётся как rollback опция, дропается через сутки

Это **production-grade replay**, не «artisan-команда на проде».

### 11.3 CLI tooling для replay + operational guarantees

- `photon:replay <aggregate-type> --target=v2 [--dry-run]` — backfill
- `photon:replay:catch-up <aggregate-type> --target=v2` — catch-up loop
  с **обязательными operational guarantees** (без них catch-up может
  никогда не завершиться при write rate > replay rate):
  - **Lag tracking**: каждая итерация замеряет remaining lag (events
    не применённых к новой projection). Если после N итераций (default
    10) lag не уменьшается монотонно — alarm + abort с явным сообщением
    «write rate exceeds replay rate, rebuild stalled».
  - **Max duration timeout**: hard limit на общую длительность catch-up
    (default 4 часа). По истечении — abort + alarm.
  - **Write rate guard**: при запуске rebuild'а система set'ит
    operational flag `bulk_operations_throttled=true`. Bulk operations
    из фазы 9 проверяют флаг и либо ждут завершения rebuild'а, либо
    отказываются с «rebuild in progress, retry later». Convention
    решается per bulk operation kind.
  - **Lag monitoring** через метрики из 2.13: dashboard показывает
    real-time lag, ETA до swap, alert если lag растёт несколько
    итераций подряд.
- `photon:replay:swap <aggregate-type> --from=v1 --to=v2` — atomic swap.
  **Pre-condition**: текущий lag < N мс (default 100мс). Если выше —
  отказывается, требует продолжить catch-up до конвергенции.
- `photon:replay:rollback` — откат на старую таблицу

### 11.4 Snapshot validation

Periodic job сравнивает snapshot с replay-результатом для catch'а bugs в
projector'ах.

### 11.5 Документация

Чек-лист «как правильно изменить schema события»: добавление поля /
переименование / удаление / breaking change / migration of historical
data. Включая решение: upcaster vs versioned event vs migration via
correction events.

### 11.6 Тесты

Создать события v1 → v2 → v3 через upcaster chain. Полный blue-green
prod-rebuild на staging: backfill → catch-up → swap → rollback. Replay
during which saga'и не вызывают дубли (replay-safety regression test).

**Done:** Можно безопасно менять schema полей aggregate без миграции
event-лога и без downtime. Saga'и replay-safe.

---

## Фаза 12. Миграция существующих сущностей

**Цель**: вся бизнес-логика проекта живёт через event store. Никаких прямых
записей в БД.

**Предусловия:** Фазы 6-11.

**Шаги** (для каждой сущности по очереди, не параллельно):

### 12.1 LegacyDataImported event class — convention + interaction с upcasters

Для миграции legacy данных используем **отдельный класс события**
`<Aggregate>LegacyImported`, а не synthetic `<Aggregate>Created`.

**Decision: legacy events НЕ проходят через upcaster registry**. Они
эмиттятся уже в текущей schema (на момент миграции) — нет смысла upcast'ить
с фантомной старой версии. Schema_version у legacy events = current при
эмите. Документация явно фиксирует.

Содержит `metadata.legacy_source`, `metadata.imported_at`,
`metadata.original_record_id`, `metadata.is_legacy = true`.

В audit UI (13.1) фильтр `is_legacy = true` отделяет реальную историю от
синтетики миграции.

### 12.2 Settings

Миграция `photon_site_settings` и `settings_locales` через
`SettingsLegacyImported` events.

### 12.3 Products / Commerce catalog

Новая projection, события для price, inventory, status. Старая таблица
мигрируется через `ProductLegacyImported`. После миграции старая таблица
read-only.

### 12.4 Pages (documents внутри workspace)

Отделение от profile. Каждая страница становится отдельным aggregate с
per-document revision history.

### 12.5 Profile

Самая сложная миграция. Старый DAG конвертируется:
- Каждый `photon_profile_revisions` row → `ProfileSnapshotImported`
- Branches → `release_id` группировка через `ProfileBranchImported`
- Audit log → перенос в `photon_events` через `ProfileAuditImported`
- Старые таблицы остаются read-only во время transition

### 12.6 Cart, Orders (если в скоупе)

Полностью event-sourced.

### 12.7 Audit перехода

Phpstan/lint правило: запрет `->save()` etc в любом app/-коде кроме
projector'ов. Исключения только в test fixtures.

### 12.8 Final regression

Отключить все legacy write-paths, проверить что весь функционал работает.

**Done:** Phpstan не находит прямых записей в БД. Profile DAG deprecated.
Legacy events чётко отделены от реальных.

---

## Фаза 13. Audit log surfacing + causation surfacing

**Цель**: «кто и когда менял что» — единый интерфейс. Включая chains
причинности и correction visibility.

**Предусловия:** Фаза 12.

**Шаги:**

### 13.1 AuditQuery сервис

Фильтрация `photon_events` по actor, по aggregate, по event_type, по дате,
по release/operation/correlation_id. Включая фильтр по
`is_correction` / `is_legacy`.

### 13.2 Causation chain UI

Для любого события показать:
- Какой command_id его породил
- Какие events через causation_id ведут к нему
- Какие events он породил (children)
- Tree view request'а через correlation_id

### 13.3 Correction chain UI

Для correction event'а показать визуальную связь к исправляемому:
«это событие исправляет вот то». Историческая лента маркирует исправленные
события как «помечено исправленным».

### 13.4 Filament panel «Audit Log»

Глобальный, с фильтрами и search.

### 13.5 Per-resource audit panel

На каждой странице view конкретного aggregate вкладка «История изменений»
(фильтр по aggregate_id).

### 13.6 Per-actor audit

«Что делал юзер X за период».

### 13.7 Per-correlation view

«Покажи все события одного request'а» — для отладки распределённых
сценариев.

### 13.8 Compliance export

CSV/JSON dump audit log за период. PII-поля маскируются по политике.

### 13.9 GDPR right-to-erasure tooling

Admin command для erasure запроса:
- Найти все события с PII субъекта
- Destroy ключ субъекта (crypto-shredding)
- Marker «erased» в metadata
- Compliance отчёт

**Done:** Любой вопрос «кто и когда» закрывается тремя кликами.
Debugging «почему это произошло» — через causation chain. GDPR erasure
автоматизирован. Correction events visible.

---

## Фаза 14. Time-travel queries

**Цель**: «покажи систему какой она была в момент T» — для compliance,
debugging, demo-режима с историческими данными.

**Предусловия:** Фазы 5 (references) и 12.

**Шаги:**

14.1 `AsOfQuery` сервис — для пары `(aggregate_id, timestamp)` возвращает
state aggregate'а на момент через replay events до T (со snapshot
ускорением из 2.8).

14.2 Bulk as-of — «дай каталог как он был в марте».

14.3 Reference resolver интеграция — `binding_kind = 'pinned_time'`
использует AsOfQuery.

14.4 UI для time-travel — в editor'е toggle «View as of T».

14.5 Performance optimization — snapshot'ы ближайшие к запрашиваемому
моменту.

14.6 Тесты edge case'ов: aggregate ещё не создан в T, aggregate был удалён
до T, события c effective_at в будущем относительно T, correction events
до T (показывает исправленное состояние, не ошибочное).

**Done:** Юзер в editor'е переключает «View as of <date>», видит сайт
каким он был.

---

## Фаза 15. Snapshots: scheduling, cleanup, validation (operational)

**Цель**: snapshot infrastructure из фазы 2 переходит в production-режим.

**Предусловия:** Фаза 2 (snapshot infra), метрики из 2.13 показывают
оптимизация нужна.

**Шаги:**

15.1 Профилирование (через метрики из 2.13).

15.2 Cron job для periodic snapshot'ов.

15.3 Snapshot cleanup (retention policy).

15.4 Snapshot validation cron.

15.5 Monitoring + alerts.

**Done:** Replay aggregate с 10к событий <100мс благодаря snapshot'у.

---

## Фаза 16. Async projections + read-your-writes UX + operational

**Цель**: тяжёлые projection-таблицы обновляются асинхронно, при этом
**пользователь не теряет ментальную модель «сохранил → вижу»**. Event log
операционно поддерживается.

**Предусловия:** Фаза 12.

**Шаги:**

### 16.1 Outbox pattern

Таблица `event_outbox` с pending-событиями для async обработки.

### 16.2 Worker

Laravel queue worker читает outbox.

### 16.3 Read-your-writes — системное решение

После dispatch команды клиент получает `last_recorded_event_id`. Read с
этим клиента **обязан показать состояние не старше этого event'а**.
Реализация:
- Sticky reads через session affinity
- Async projections с awaiting
- Fallback на sync projection

### 16.4 Идемпотентность projector'ов

Корректная работа при повторной обработке.

### 16.5 Async projections для тяжёлых случаев

Full-text search, analytics rollups, large aggregations.

### 16.6 Operational: partitioning + cold storage

- Partitioning `photon_events` по `recorded_at` (monthly partitions)
- Cold storage (S3/Glacier) для partitions старше N лет
- Retention policy
- Monitoring

**Done:** Поиск через Meilisearch обновляется async, hot write-path не
страдает. Юзер всегда видит свои свежие записи. Event log
партиционирован.

---

## Фаза 17. CRDT / real-time co-editing

**Цель**: несколько редакторов одновременно работают над одним document'ом.

**Предусловия:** Фазы 6-12.

**Шаги:**

### 17.1 Document content vs metadata — separate aggregates (silent trap fix)

**Проблема**: Y.Doc snapshot конвертируется в `DocumentUpdated` event,
который инкрементирует aggregate_version. При активном co-editing это
event эмиттится каждые N секунд от нескольких клиентов — **optimistic
concurrency постоянно ломается**.

**Decision**: разделить content и metadata на **разные aggregate'ы**:
- `Document` aggregate — metadata, publish state, references, settings.
  Optimistic concurrency через aggregate_version обычная.
- `DocumentBody` aggregate — CRDT content. Events
  `DocumentBodyApplied(yjs_update_blob)`. **Не использует
  aggregate_version для optimistic concurrency** (CRDT гарантирует
  безопасный merge на уровне Y.Doc'а).

Связь — через `Document.body_ref` (Reference, фаза 5).

UI редактирует metadata через одну форму (с обычным concurrency control)
и body через CRDT-редактор отдельно.

### 17.2 Yjs интеграция в studio

Tiptap уже поддерживает, расширить на весь document tree.

### 17.3 Y.Map для блоков

Структура photon document representable в CRDT.

### 17.4 Yjs persistence + blob storage

Periodic snapshot Y.Doc state, конвертация в `DocumentBodyApplied` event.

**Blob storage decision** (без неё event log распухает в МБ-строки):
- `DocumentBodyApplied.payload` содержит **только ссылку**:
  `{ snapshot_url: "s3://...", size_bytes, checksum }`
- Сам Y.Doc snapshot blob лежит в **permanent S3 bucket** (тот же что в
  1.6 для файлов, отдельный prefix `crdt-snapshots/<document_id>/<event_id>`)
- Загрузка через тот же two-phase pattern что и file uploads (фаза 10.7):
  staging upload → команда → projector копирует в permanent → emit
  `DocumentBodyApplied` со ссылкой
- Read path: `DocumentBody` aggregate при load fetch'ит blob по URL
  параллельно с replay events
- Cold storage: старые snapshot'ы (за пределы периода активного
  редактирования) могут переезжать в Glacier по той же retention policy
  что фаза 16.6

### 17.5 Conflict-free merge

CRDT гарантирует — на event-уровне не пытаемся merge.

### 17.6 Presence

Multi-cursor indicators, awareness who's-editing-what.

### 17.7 Authority model

Кто решает конфликты при rejoin (last-writer-wins по default'у).

### 17.8 Тесты

Два клиента редактируют один блок — оба видят изменения, событие в логе
одно. Параллельно metadata редактируется без конфликтов с body.

**Done:** Команда из 5 редакторов работает без блокировок. Metadata и
body редактируются независимо.

---

## Фаза 18. Polish

**Цель**: DX, документация, debug-tooling. Превращение работающей системы
в конфетку.

**Предусловия:** Все предыдущие фазы.

**Шаги:**

### 18.1 CLI tooling

- `photon:event:show <event-id>` — детали события + causation chain
- `photon:aggregate:show <type> <id>` — текущий state + history
- `photon:replay <aggregate-type> --target=v2 [--dry-run]`
- `photon:upcaster:test`
- `photon:saga:show <id>` — workflow state and history
- `photon:correlation:show <id>` — все events и saga'и одного request'а
- `photon:correction:chain <event-id>` — цепочка correction'ов

### 18.2 Debug UI

- Event stream viewer (live tail)
- Replay simulator
- Projector inspector
- Saga inspector (включая Temporal Web UI integration)
- Correlation tree viewer

### 18.3 Performance dashboards

Поверх метрик из 2.13.

### 18.4 Документация для команды

- Onboarding гайд
- Cookbook
- Troubleshooting
- ADR archive
- Saga playbook (Temporal patterns, replay-safety checklist)
- Schema evolution playbook

### 18.5 Code generation — full version

Расширение minimal generator'а из 3.7. Полные templates: миграцию,
projection-модель, события (Created/Updated/Deleted), command, handler,
projector, тесты (`AggregateTestCase`, `ProjectionTestCase`,
`UpcasterTestCase`), Filament Resource через `EventSourcedResource`,
saga-template если требуется.

### 18.6 Migration toolkit

Reusable Laravel-команды для импорта legacy через `LegacyDataImported`.

### 18.7 SDK для kit-авторов

API для создания событий, валидации схем, интеграции с photon event store.

**Done:** Новый разработчик добавляет полностью event-sourced сущность за
полдня.

---

## Cross-cutting контрольные точки

Эти проверки должны выполняться **на каждой фазе**:

- **Tests** — `AggregateTestCase`, `ProjectionTestCase`, `ReplayTestCase`,
  `UpcasterTestCase`, `CorrectionTestCase`, `WorkflowTestCase`.
  Контрактные тесты для public API.
- **Type safety** — phpstan на максимальном уровне.
- **No direct writes** — runtime guard через `ReadOnlyProjection` trait
  (всегда), phpstan custom rule (defense-in-depth).
- **Migrations reversibility** — каждая миграция имеет рабочий `down()`.
- **Performance budget с измерительной инфраструктурой** —
  observability из 2.13. Бюджет: write latency < 50ms p99, read latency
  < 20ms p99, async projection lag < 1s p95. Превышение = блокер мерджа.
- **PII handling** — каждое событие с PII покрыто тестом encryption и
  erasure (crypto-shredding).
- **Causation chain integrity** — каждый command/event тестом проверяет
  причинно-следственные ID.
- **Saga replay-safety** — каждая saga (Temporal workflow) тестом
  проверяет `assertNoSideEffectsDuringReplay`.
- **ReplayContext exception cleanup** — regression test что флаг
  сбрасывается после exception в projector.

---

## Что отложено в v2 (форвард-секция)

Эти аспекты **сознательно не делаются в v1** — добавятся отдельным
планом v2:

- **Multi-tenancy через `stancl/tenancy`** — schema-per-tenant. Изоляция
  на уровне БД-схем, текущие миграции v1 запустятся для каждой новой
  tenant-схемы без модификаций. Cross-tenant queries (если нужны) —
  отдельный механизм через cross-schema queries Postgres.
- **Multi-tenant test strategy** — слоистая: unit single, integration
  single, dedicated cross-tenant isolation suite, lint-правило на
  явный schema selection.
- **Cross-tenant lint rule** — с escape hatch для системных jobs
  (`@allow-cross-schema: reason` аннотация).
- **Tenant-bounded releases** — формальный механизм запрета cross-tenant
  publish. (В schema-per-tenant модели это естественно — release живёт
  в схеме своего tenant'а.)
- **Tenant-aware metrics** — разделение метрик по tenant'ам в
  observability.
- **Tenant-aware admin** — суперадмин видит данные через схемы.

v2 plan будет написан после стабилизации v1.

---

## Покрытие болезненных сценариев — чек-лист

После завершения всех фаз v1 проверяем что каждый сценарий закрыт:

- [ ] **Per-item revision history** — фаза 6
- [ ] **Restore previous version** — фаза 6
- [ ] **Drafts vs published** — фаза 6
- [ ] **Correction of erroneous events** — фазы 2.7, 6, 13.3
- [ ] **Correction events не вызывают concurrency conflicts** — фазы 1.8, 2.7, 6
- [ ] **Atomic publish группы изменений** — фаза 8
- [ ] **Release не выбивает параллельных draft-пользователей** — фазы 8.5
- [ ] **Stale draft после release publish (mark-then-rebase)** — фаза 8.5.1
- [ ] **Release versions через dedicated table, не JSON map** — фаза 8.5
- [ ] **DraftAwareProjectionRegistry для ReleasePublisher** — фаза 8.5.3
- [ ] **CRDT blob storage в S3, не в event payload** — фаза 17.4
- [ ] **Reversible bulk operations (state-only)** — фаза 9
- [ ] **Compensating transactions (with side effects)** — фазы 9, 10
- [ ] **Cross-aggregate workflows / sagas (Temporal)** — фаза 10
- [ ] **Saga replay-safety при rebuild** — фазы 2.10, 10.3, 11.2
- [ ] **ReplayContext восстанавливается при exception** — фаза 2.10
- [ ] **File uploads two-phase через Temporal** — фазы 4, 10
- [ ] **Cross-aggregate reads (JOIN vs denormalized)** — фаза 7
- [ ] **Release contents query** — фазы 7.6, 8
- [ ] **Time-travel «как было во вторник»** — фаза 14
- [ ] **Schema drift handling (upcasters)** — фаза 2.6
- [ ] **Schema breaking changes (versioned events)** — фаза 11.1
- [ ] **Zero-downtime projection rebuild** — фаза 11.2
- [ ] **Catch-up loop с timeout/alarm/throttle** — фаза 11.3
- [ ] **Audit для compliance** — фаза 13
- [ ] **GDPR right-to-erasure (crypto-shredding)** — фазы 2.11, 13.9
- [ ] **Causation/correlation для debugging** — фазы 2.12, 13.2
- [ ] **Correlation propagation в Temporal workflows** — фаза 2.14
- [ ] **Cross-entity references с pinning** — фаза 5
- [ ] **Demo mode с sample data** — фаза 5
- [ ] **CRDT co-editing без conflicts с metadata** — фаза 17.1
- [ ] **Optimistic concurrency через aggregate_version** — фазы 2, 6
- [ ] **Concurrency корректна при Filament tab navigation** — фаза 3.4
- [ ] **Disaster recovery через replay** — фаза 11
- [ ] **Performance на больших aggregate'ах** — фазы 2.8, 15
- [ ] **Filament не ломает инвариант (включая repeaters, files, bulk)** —
  фазы 3, 4
- [ ] **Schema evolution без потери истории** — фазы 2.6, 11
- [ ] **Bulk import 1M записей с возможностью отката** — фазы 9, 16
- [ ] **Read-your-writes UX через async projections** — фаза 16
- [ ] **Operational: partitioning + cold storage** — фаза 16
- [ ] **Legacy events не проходят через upcasters** — фаза 12.1
- [ ] **Snapshot invalidation при correction** — фаза 2.8
- [ ] **Scheduled releases через Temporal** — фаза 8.11

Если хоть один пункт не закрыт по итогам — план v1 не выполнен.

**Не в скоупе v1** (отложено в v2):
- Multi-tenancy через `stancl/tenancy`
- Tenant-bounded releases (формальный механизм)
- Cross-tenant query/lint правила
