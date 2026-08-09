# План: PII crypto-shredding / GDPR right-to-erasure для ES-движка (`platform-pii`)

Дата: 2026-08-08. Рабочая область: `new/kotlin`. Статус: план (working artifact, не контракт).

## 1. Задача и как я её понял

Спроектировать и расписать до фазы систему, которая даёт Photon v2 (Kotlin/Spring Boot 4.1,
собственный Postgres ES-движок) право на забвение по GDPR: персональные данные, попавшие в
payload событий в `ES_EVENT.JSON_DATA`, должны становиться **невосстановимо недоступными** по
запросу эразации субъекта — без нарушения инварианта append-only лога (D-004: «Nothing is ever
updated or deleted in `ES_EVENT`»). Механизм — **crypto-shredding через уничтожение per-subject
DEK**: PII-поля шифруются на записи ключом субъекта, ключ уничтожается на эразации, шифротекст
остаётся в логе как нечитаемый tombstone.

План охватывает: новый модуль `platform-pii` (self-registering starter), тип `EncryptedField<T>`,
`PiiKeyStore` (JDBC + Master Key envelope), индекс «субъект → события», сервис и REST-контроллер
эразации/экспорта, миграции, точку врезки в сериализацию движка, и — обязательно — три вещи,
которые при проектировании этой системы нельзя обойти: **акторский email/displayName уже лежит
плейнтекстом в `ES_EVENT.METADATA`** (это PII вне payload), **снапшоты агрегатов** могут нести
плейнтекст состояния, и **у движка нет append-хука**, через который индекс наполнялся бы
атомарно с записью события. Все три — фазы плана, а не «потом».

## 2. Карта текущего состояния (as-is)

### 2.1 ES-движок: где сериализуется событие и где врезаться

- `platform-eventsourcing/src/main/kotlin/com/photon/eventsourcing/repository/EventRepository.kt` —
  `appendEvent` делает `objectMapper.writeValueAsString(event)` и INSERT в `ES_EVENT`
  (`JSON_DATA`, `JSON_VERSION`, `METADATA`); `toEvent` читает строку → `readTree` →
  `registry.upcasterChain.upcast(...)` → `objectMapper.treeToValue(node, registry.eventClass(eventType))`.
  **Точка врезки шифрования = Jackson-модуль на маппере** (сериализация/десериализация поля), а
  не правка SQL: upcaster'ы работают с JSON-нодой, шифро-конверт для них — непрозрачный лист.
- `EventWithId` (`domain/Primitives.kt`) — `id, transactionId, eventType, event, metadata`.
- `AggregateStore.save` (`store/AggregateStore.kt`, символ `save`) — цикл
  `appended += eventRepository.appendEvent(aggregateId, version, event, metadata)` внутри одной
  транзакции; после цикла `maybeSnapshot`. **Здесь единственное место, где движок знает
  (event, EventWithId) парой в транзакции записи** — естественная точка для хука наполнения
  индекса (аналог `PiiSubjectEventIndex.indexEvent` из PHP, который вызывался из EventStore на
  append).
- `CommandGateway.send` (`gateway/CommandGateway.kt`) — interceptor chain + OCC-retry + idempotency
  (`send(command, idempotencyKey)`); `AggregateStore.save(aggregate, metadata = CommandContext.current().build())`.
  Idempotency-ключ = готовый механизм для «эразировать дважды = no-op».

### 2.2 Поправка к условию задачи: маппер `eventSourcingObjectMapper` — не тот, кто работает в проде

В задании сказано: «The ObjectMapper is a bean named `eventSourcingObjectMapper`». Это **неверно
для работающего приложения**. В `EventSourcingAutoConfiguration.eventSourcingObjectMapper` стоит
`@ConditionalOnMissingBean(ObjectMapper::class)` — бин создаётся только когда ObjectMapper в
контексте вообще нет. В полном приложении `platform-web` тянет spring-boot-starter-web, Boot 4.1
регистрирует свой primary `jacksonJsonMapper` (проверено по байткоду
`spring-boot-jackson-4.1.0.jar` → `org.springframework.boot.jackson.autoconfigure.JacksonAutoConfiguration.jacksonJsonMapper`),
поэтому fallback-бин движка подавлен, и `EventRepository`/`AggregateStore`/`AuditStore` получают
**Boot-овский primary маппер**. Последствия для дизайна: PII-модуль Jackson надо регистрировать
на primary-маппере (см. 2.6), а fallback-маппер движка (голые контексты, тесты движка) — научить
подхватывать `JacksonModule`-бины.

### 2.3 PII уже есть в логе: акторский email в METADATA

- `domain/EventMetadata.kt` → `ActorSnapshot(id, kind, displayName, email)` — **email и displayName
  сериализуются плейнтекстом** в `ES_EVENT.METADATA` (JSONB).
- Заполняет их `modules/auth-identity/src/main/kotlin/com/photon/identity/internal/AuditCommandInterceptor.kt`
  (`ctx.actor = EventMetadata.ActorSnapshot(..., displayName = actor.displayName, email = actor.email)`)
  — из `ActorResolver` (OIDC-claims). Т.е. **каждое событие под авторизованным актором уже несёт
  PII актора вне payload**, и шифрование полей payload эту PII не покроет. Это не «будущая
  проблема» — это данные в проде (seeded-записи пишутся через SERVICE-актор, но любые команды
  админа — через USER).
- `platform-audit/.../internal/AuditStore.kt` (`query`, `findByCorrelation`, `exportByAggregate`) —
  читает METADATA тем же маппером, десериализацию оборачивает в `runCatching` (сбой → актор
  `null` + warning, не 500). Это определяет требование к метаданным после шифрования: сбой
  дешифровки не должен ронять чтение.

### 2.4 Снапшоты: состояние агрегата сериализуется тем же маппером

- `store/AggregateStore.kt` — `loadFromSnapshot` (`objectMapper.readValue(row.json, aggregateClass)`)
  и `maybeSnapshot` → `repository/AggregateRepository.kt` `createAggregateSnapshot` —
  `objectMapper.writeValueAsString(aggregate)`. Если `@EventSourcingHandler` копирует reveal()'нутый
  плейнтекст в поля состояния, снапшот = плейнтекст PII в `ES_AGGREGATE_SNAPSHOT.JSON_DATA`, и
  уничтожение DEK его не тронет. ADR-0005 (PHP) прямо требует инвалидацию снапшотов затронутых
  агрегатов при эразации — переносим.

### 2.5 Tenancy и миграции: куда лягут таблицы PII

- `platform-tenancy/src/main/kotlin/com/photon/tenancy/TenantFlywayMigrator.kt` +
  `TenantModuleMigrations(module, locations, historyTable="flyway_history_<module>")` — доменный/платформенный
  модуль регистрирует **свою** Flyway-линию; коллизий версий между модулями нет (каждая линия в
  своём history-таблице). Базовая линия tenant = `classpath:db/migration` (см.
  `TenancyProperties.tenantMigrationLocations`); там лежат V1..V9 движка
  (`platform-eventsourcing/src/main/resources/db/migration/V2..V9`).
- Пример регистрации линии: `modules/seo/.../SeoAutoConfiguration.kt` →
  `seoTenantMigrations()`; `modules/site/.../SiteAutoConfiguration.kt` →
  `photonSystemNamespace()` для `KeyNamespaceReservation` (прецедент для `pii`-неймспейса).
- `photon-core/.../namespace/KeyNamespaceRegistry.kt` — арбитраж префиксов `@EventType`; `@EventType`
  обязан быть `"ns.aggregate.event"` и уникальным глобально (`HandlerRegistry` валидирует
  дубликаты на старте).

### 2.6 Seam для Jackson-модуля в Boot 4.1 (проверено по байткоду)

`spring-boot-jackson-4.1.0.jar` → `JacksonAutoConfiguration$JacksonJsonCustomizerConfiguration$StandardJsonMapperBuilderCustomizer`
принимает `Collection<tools.jackson.databind.JacksonModule>` — **Boot сам подбирает бины
`JacksonModule` и ставит их на primary-маппер**; плюс есть
`org.springframework.boot.jackson.autoconfigure.JsonMapperBuilderCustomizer` (сигнатура
`customize(tools.jackson.databind.json.JsonMapper.Builder)`). Значит PII-модулю достаточно
объявить `@Bean fun piiJacksonModule(): JacksonModule` — в полном приложении он попадёт на
маппер движка автоматически. Fallback-маппер движка — только через новую маленькую врезку (фаза 0).

### 2.7 Старое PHP-решение — поведенческий референс (всё перепроверено по коду)

`old/pkg/php/photon-foundation/photon/src/VersionedState/Pii/`:
- `EncryptedField` (`EncryptedField.php`) — VO: `of(plaintext, subject)`, `shredded(subject)`,
  `reveal()` бросает `PiiKeyDestroyedException`, конверт `{__photon_pii__: true, subject, nonce,
  ciphertext}` / `{..., shredded: true}`; AAD = `eventClass::propertyName`;
  `sodium_crypto_aead_xchacha20poly1305_ietf_*`.
- `KeyVaultDriver` + `DatabaseKeyVaultDriver` — контракт: `get/create/destroy/isDestroyed`;
  destroy **идемпотентен и необратим** (NULL + `destroyed_at`, строка не удаляется — аудит-след);
  `create()` на уничтоженном субъекте **бросает** (never resurrect); `pii_keys(subject PK,
  key_material NULLable, created_at, destroyed_at)`.
- `PiiFieldOwnershipResolver` + `HasPiiSubjects` — карта «поле → субъект» (или `*` для всех полей).
- `PiiSubjectEventIndex` (`photon_pii_subject_event_links`, unique `(subject, event_id, field_name)`,
  индекс `(subject, append_order, event_id)`) — `indexEvent()` вызывается на append.
- `Events/PiiSubjectErased` — CorrectionEvent с metadata `{isCorrection, correctsEventId, erased,
  erasedAt, erasedSubject, erasedFields}`; `Commands/PiiEraseCommand` — destroy ключа → проход по
  кандидатам из индекса → marker-события на каждый затронутый event (dedupe-таблица) → compliance
  отчёт (scanned/marked/already_marked/failed).
- ADR `0005-pii-crypto-shredding.md` — per-subject ключ; keyvault приоритетно Vault/KMS; PII-поля
  объявляются явно; снапшоты до эразации инвалидируются; `PiiKeyDestroyedException` на чтении —
  проекторы пишут tombstone-строку, а не падают; лог-скраббинг обязателен.
- Миграции: `2026_05_03_020000_create_pii_keys_table.php`,
  `2026_05_20_000002_create_pii_subject_event_links_table.php` (с backfill),
  `2026_05_20_000001_create_pii_erasure_marker_dedupes_table.php`.

Отличия от новой задачи: PHP хранил **сырой DEK** в БД; новая директива — DEK, завёрнутый
Master Key (envelope encryption). KMS-бэкенд в стеке уже есть (STACK.md §13: AWS SDK 2.46.21,
используется platform-storage для S3/MinIO).

### 2.8 Прецедент криптографии в кодовой базе

`modules/auth-identity/src/main/kotlin/com/photon/identity/internal/OAuthStateCodec.kt` — уже есть
**JDK AES-256-GCM** (`Cipher.getInstance("AES/GCM/NoPadding")`, `GCMParameterSpec`), ключ из
секрета конфигурации. Никакой BouncyCastle в стеке нет и не нужен.

### 2.9 Что уже зафиксировано по скоупу

- `new/kotlin/docs/SMART_GAPS.md` строка 3: **P0 — PII crypto-shredding / GDPR right-to-erasure**,
  статус «Absent — no `pii` context is built».
- `new/docs/decisions/D-004-event-sourcing-engine-schema.md`: `ES_EVENT` append-only, никаких
  update/delete — план обязан не нарушать (и не нарушает: ни одной мутации строк лога).
- Плана/решения по PII в `doc/decisions/INDEX.md` и `new/docs/decisions/Index.md` **нет** — ничего
  не «отменяем», всё новое.

## 3. Целевая архитектура (to-be)

### 3.1 Модуль и направление зависимостей

```
modules/<domain> (события с PII)  ──►  platform-pii  ──►  platform-eventsourcing (движок)
                                                            ▲  (движок НЕ знает про pii)
      domain events: data class UserCreated(val id: UUID, val email: EncryptedField<String>)
```

- Новый Gradle-модуль `platform-pii` — self-registering starter (свой
  `META-INF/spring/...AutoConfiguration.imports`), в духе `platform-audit`/`platform-samplekit`.
- `platform-pii` зависит от: `platform-eventsourcing` (типы Event/EventWithId/EventMetadata, бин
  CommandGateway для marker-событий), `platform-tenancy` (линия миграций `TenantModuleMigrations`),
  `platform-web` (контроллер, GlobalErrorHandler), `photon-core` (порты `AuthorizationPolicy`/
  `ActorResolver`, `KeyNamespaceReservation`), `platform-persistence` (jOOQ для чтений).
- Движок остаётся PII-агностичным: он видит только JSON-конверты. Два маленьких сеam'а в движке
  (фаза 0) — это «слот-инфраструктура», не фича.
- `EncryptedField<T>` живёт **в platform-pii**, не в движке (правило проекта: конкретные компоненты
  — в фича-пакетах; движок — минимальное ядро, см. его KDoc «Deliberate non-goals kept out to
  stay a minimal core»).

### 3.2 Схема потоков

**Запись (append)**
```
CommandGateway.send(cmd) → @CommandHandler → apply(Event с EncryptedField)
→ AggregateStore.save (одна транзакция):
    appendEvent → mapper (с PII-модулем): EncryptedField → шифрование DEK(subject),
                  конверт {"__photon_pii__":true,"v":1,"subject","nonce","ciphertext"} → JSON_DATA
    → EventAppendListener (новый сеam движка): PiiSubjectIndex.upsert(subject, event_id,
      aggregate_id, aggregate_type, event_type, field_name) — в той же транзакции
    → maybeSnapshot (состояние хранит EncryptedField VO — плейнтекст в снапшот не попадает)
```

**Чтение (replay/load/проекции/аудит)**
```
toEvent: readTree → upcast (конверт — непрозрачный лист) → treeToValue
  → PII-десериализатор: ключ жив → reveal; ключ уничтожен → EncryptedField.shredded(subject)
  (НЕ исключение! — иначе replay/проекции падают; throw только на reveal() у потребителя)
```

**Эразация (erasure)**
```
PiiController POST /api/pii/v1/subjects/{id}/erasure
→ AuthorizationPolicy.permit(actor, "pii:erase", subject) — fail-closed (SERVICE | tenant-matched admin)
→ PiiErasureService.erase(subject):
    1. PiiKeyStore.destroy(subject)   ← необратимый шаг; destroy идемпотентен;
       create() для уничтоженного субъекта впредь бросает (never resurrect)
    2. index lookup: события и поля субъекта (bounded-батчами)
    3. DELETE снапшотов агрегатов затронутых событий (ES_AGGREGATE_SNAPSHOT — это НЕ ES_EVENT,
       мутация разрешена; инвариант D-004 не нарушается)
    4. CommandGateway.send(RequestSubjectErasure(subject), idempotencyKey=subject)
       → PiiErasureLog-агрегат (id=subject) применяет PiiSubjectErased
       (@EventType "photon.pii.subject-erased", namespace "pii"); no-op guard: уже стёрт → пусто
    5. PiiReadModelScrubber-бины (SPI модулей): NULL'ят PII-колонки read-моделей
    6. Compliance-отчёт: {subject, key_destroyed_at, events: [{event_id, event_type, fields[]}],
       snapshots_dropped, scrubbers[], legacy_plaintext_rows, already_erased}
```

**Экспорт (GDPR access/portability)**
```
PiiController GET /api/pii/v1/subjects/{id}/export
→ permit(actor, "pii:export", subject)
→ PiiExportService: index → ES_EVENT rows (jOOQ, батчи) → treeToValue (дешифровка)
  → поля субъекта плейнтекстом, поля других субъектов маскированы, shredded-поля → {"shredded":true}
  → если субъект уничтожен → 410 Gone {erased_at}
```

### 3.3 Классы и контракты (по модулям)

**platform-eventsourcing (два сеam'а, фаза 0)**
- `EventAppendListener` (новый, `repository/` или `gateway/`): `fun afterAppend(event: Event, stored: EventWithId<Event>)`; `AggregateStore.save` собирает через `ObjectProvider<EventAppendListener>` и вызывает после каждого `appendEvent` внутри транзакции; пустой список = поведение как раньше.
- Fallback-маппер `EventSourcingAutoConfiguration.eventSourcingObjectMapper` начинает принимать `ObjectProvider<tools.jackson.databind.JacksonModule>` и подмешивать их в `JsonMapper.builder()`.

**platform-pii**
- `PiiProperties` — префикс `photon.pii.*`: `master-key.provider` (`env`|`kms`), `master-key.env-var`, `kms.*` (key-id, region), `sample-enabled` (dev-демо, default false).
- `EncryptedField<T>` — VO: `of(value, subject)` (subject non-blank), `reveal(): T` (throw `PiiKeyDestroyedException` на shredded), `isShredded()`, `subject()`, `toString()` = `EncryptedField(subject=…, encrypted|shredded)` — **никакого плейнтекста в toString/лог** (ADR-0005 лог-скраббинг).
- `PiiAead` — AES-256-GCM (JDK, прецедент `OAuthStateCodec`), 12B nonce, AAD = `"<subject>::<propertyName>"` (имя поля доступно в serializer через `gen.outputContext.currentName()` и в deserializer через `p.parsingContext.currentName()`; переименование PII-поля события = документированный breaking change, как в PHP).
- `PiiJacksonModule` — `@Bean JacksonModule`: сериализатор/десериализатор `EncryptedField`; десериализатор: ключ жив → plaintext; ключ отсутствует/уничтожен → `shredded`; повреждённый конверт → `PiiCiphertextCorruptedException` (fail-closed, не молча null).
- `MasterKeyProvider` — SPI: `fun masterKey(): ByteArray` (32B). `EnvMasterKeyProvider` (дефолт, переменная окружения, base64) + `KmsMasterKeyProvider` (AWS SDK — уже в стеке; `@ConditionalOnProperty photon.pii.master-key.provider=kms`). **Отсутствие мастер-ключа на старте = fail boot** (см. 🔴 #1).
- `PiiKeyStore` — интерфейс: `get(subject): ByteArray?`, `getOrCreate(subject): ByteArray`, `create(subject)`, `destroy(subject)`, `isDestroyed(subject)`. `JdbcPiiKeyStore` — таблица `pii_subject_key`; DEK хранится **завёрнутым** мастер-ключом (`AES-GCM, AAD=subject, wrap-версия`); destroy = `key_wrap=NULL, destroyed_at=now()` (строка остаётся — аудит-след); `create()` на destroyed → throw.
- `PiiSubjectIndex` — upsert в `pii_subject_event_index`; `fieldsFor(subject)` / `eventsFor(subject, batch)`.
- `PiiIndexAppendListener : EventAppendListener` — рефлексия по полям события (кэш по классу, как `HandlerRegistry` делает MethodHandle'ы): поля типа `EncryptedField` → `subject()`; плюс поля `EventMetadata.actor` (фаза 9). Никакой дешифровки — субъект живёт в самом VO.
- `PiiErasureLog` — `@Aggregate(type = "PiiErasureLog")` + `RequestSubjectErasure` (`@AggregateId` = subject UUID/строка), `PiiSubjectErased` (`@EventType("photon.pii.subject-erased")`), no-op guard `if (erased) return`. → 🔴 #4.
- `PiiErasureService` — оркестрация (шаги 1–6 выше); порог: если destroy уже был (идемпотентно), повторный erase возвращает прошлый отчёт.
- `PiiExportService` — экспорт (см. 3.2), лимиты/батчинг, 410 для destroyed.
- `PiiController` — `/api/pii/v1`; вызывают `AuthorizationPolicy.permit` сами (контроллер — не command path, HostAuthorizationPolicy туда не вмешивается).
- `PiiReadModelScrubber` — SPI: `fun scrub(subject): ScrubReport`; модули-registry через `ObjectProvider`; fail-closed: падение скраббера ≠ потеря ключа (ключ уже уничтожен — шаг 1), но отчёт фиксирует.
- `PiiAutoConfiguration` — бин-фабрика всего выше + `KeyNamespaceReservation(namespace = "pii", owner = "platform-pii")` + `TenantModuleMigrations(module = "pii", locations = ["classpath:db/migration/tenant/pii"])`.

**Миграции** (`platform-pii/src/main/resources/db/migration/tenant/pii/`, линия `flyway_history_pii`):
- `V1__pii_subject_key.sql`: `pii_subject_key(subject TEXT PK, key_wrap BYTEA NULL, wrap_version INT NOT NULL, master_key_id TEXT NULL, created_at TIMESTAMPTZ, destroyed_at TIMESTAMPTZ NULL)` + index по `destroyed_at`.
- `V2__pii_subject_event_index.sql`: `pii_subject_event_index(subject TEXT, event_id BIGINT, aggregate_id UUID, aggregate_type TEXT, event_type TEXT, field_name TEXT, created_at TIMESTAMPTZ, UNIQUE(subject, event_id, field_name), INDEX(subject, event_id), INDEX(event_id))`. (Порядок событий в новом движке — `(transaction_id, id)`, отдельный append_order не нужен — `event_id` BIGSERIAL монотонен; в отличие от PHP-схемы.)

**Backfill**: не нужен (сознательно). Шифрование и индекс вводятся одним деплоем; старые строки не содержат конвертов — индексировать нечего. Исключение — legacy-метаданные (фаза 9, шаг 4).

### 3.4 Q1–Q7 по каждой capability

**Capability: `EncryptedField<T>` + шифрование на маппере**
- Q1: фича, не механика ядра. Litmus: «будет ли второй контрибьютор?» — да, любой домен с PII-событиями; «можно ли назвать без имени продукта?» — можно, но это конкретный компонент → живёт в platform-pii, а не в движке.
- Q2: владелец extension point — platform-pii (тип + сериализатор + keystore); движок не импортирует `com.photon.pii.*` нигде. Проверяемо: `grep -rn "com.photon.pii" platform-eventsourcing/` = пусто (фаза 11, ArchUnit).
- Q3: зарегистрированная абстракция — JacksonModule-бин (`tools.jackson.databind.JacksonModule`), который Boot 4.1 сам подбирает на primary-маппер (2.6); плюс значение-объект `EncryptedField`.
- Q4: сам модуль — и extension, и core: он врезается в маппер движка И владеет своими registry (`PiiReadModelScrubber`, `MasterKeyProvider`).
- Q5: гейт «нет keystore/мастер-ключа» — fail-closed на старте (🔴 #1); на чтении уничтоженного ключа — tombstone (не exception), на `reveal()` — exception. Никакого «тихого плейнтекста» (🔴 #3).
- Q6: декларативный топ-левел: одна строка `include("platform-pii")` в `settings.gradle.kts` + одна строка `implementation(project(":platform-pii"))` в `bootstrap/build.gradle.kts`; хост больше ничего не учит.
- Q7: состояние сериализатора — статичные кэши рефлексии (по классу события), строятся на старте, идемпотентны, между запросами не меняются; DEK-кэш **отсутствует** (ключ читается из per-tenant БД на каждое событие) — никакого cross-tenant bleed. Документировать цену (1 DB-чтение на поле на чтение события) и что destroy() не требует эвикции.

**Capability: `PiiKeyStore` + Master Key envelope**
- Q1: фича (конкретное хранилище ключей).
- Q2: владелец — platform-pii; SPI `MasterKeyProvider` владеет platform-pii, реализации — env (в модуле) и kms (в модуле, `@ConditionalOnProperty`).
- Q3: форма — интерфейс + бин-коллекция (`ObjectProvider`), дефолт `@ConditionalOnMissingBean`.
- Q4: нет внутренних extension point'ов кроме MasterKeyProvider.
- Q5: отсутствие ключа → отказ старта; create на destroyed → throw; destroy идемпотентен; повреждение key_wrap → `PiiCiphertextCorruptedException` на get (не молчальный null).
- Q6: конфиг, не код: `photon.pii.master-key.provider` + env-var/KMS props.
- Q7: без состояния (всё в БД); destroy пишет NULL — последующие чтения видят shredded.

**Capability: `PiiSubjectIndex` + наполнение на append**
- Q1: фича (конкретный индекс), но наполнение — через новый сеam движка `EventAppendListener` (слот-инфраструктура, Q1-ответ: это ядро, потому что у него будет >1 реализации: аудит-метаданные, будущие cross-агрегатные индексы).
- Q2: сеam объявляет platform-eventsourcing (потребитель вклада), реализации регистрируются сами; pii импортирует движок, движок — нет.
- Q3: интерфейс `EventAppendListener` — класс-строка/бин без инстанс-состояния.
- Q4: да — сам индекс расширяем (payload-поля, metadata-поля) через одну реализацию; новые источники полей = правки внутри platform-pii (не registry — их пока один).
- Q5: индекс пишется в той же транзакции, что и событие — потеря/расхождение невозможны (read-your-writes); fail-closed: upsert-ошибка валит транзакцию записи (не «тихо не заиндексировали»).
- Q6: ноль изменений топ-левела (бин сам регистрируется).
- Q7: статичный кэш рефлексии на старте; строки — в per-tenant БД.

**Capability: эразация (`PiiErasureService` + `PiiErasureLog` + скрабберы)**
- Q1: фича.
- Q2: владелец — platform-pii; SPI `PiiReadModelScrubber` — владелец-потребитель (модули-владельцы read-моделей регистрируют реализации).
- Q3: интерфейс-бин + определение-значение `EraseReport` (data class).
- Q4: да — `PiiReadModelScrubber` (каждый read-модель-владелец регистрирует свой), `MasterKeyProvider`.
- Q5: гейты — authorize fail-closed (контроллер), идемпотентность (idempotencyKey=subject + no-op guard агрегата), необратимость (destroy первым), снапшоты удаляются (D-004 не затронут — ES_AGGREGATE_SNAPSHOT мутируем), скраббер-ошибки не «проглатываются» — в отчёте.
- Q6: одна строка в composition root; демо-агрегат `SamplePii` — за dev-профилем (`photon.pii.sample-enabled`, default false) — прод не загрязняется.
- Q7: сервис без состояния; marker-агрегат — обычный ES-агрегат (OCC + idempotency движка).

**Capability: экспорт и REST**
- Q1: фича.
- Q2: владелец — platform-pii.
- Q3: DTO-классы (`EraseRequest`, `ExportEnvelope`) — определение-значения.
- Q4: нет.
- Q5: authorize на каждый вызов через `AuthorizationPolicy.permit(actor, "pii:erase"|"pii:export", subject)`; 404 неизвестный субъект, 409 уже стёрт (или 200 с `already_erased` — см. 🔴 в 6.5? нет — фиксирую: повторный erase = 200 + прошлый отчёт, экспорт стёртого = 410), 422 пустой/невалидный subject; размер экспорта батчится (лимит событий на ответ + пагинация).
- Q6: маршрут в модуле.
- Q7: без состояния; чтения — через routing DataSource (tenant-scoped по Host, как `AuditStore`).

**Capability: метаданные актора (фаза 9)** — см. 🔴 #2.

### 3.5 Инварианты (новые)

1. `ES_EVENT` не мутируется ни при каких операциях PII (проверяется тестом: эразация не выдаёт UPDATE/DELETE по ES_EVENT).
2. PII-поле в состоянии агрегата — только `EncryptedField` VO; `reveal()` в `@EventSourcingHandler`/состояние запрещён (тест-канон + снапшот-проверка).
3. Уничтоженный субъект: `create()` бросает, `get()` → null, чтение события → shredded, экспорт → 410.
4. Индекс заполняется атомарно с append (read-your-writes) — инвариант проверяется транзакционным тестом (откат append откатывает индекс).
5. Снапшоты агрегатов, затронутых эразацией, удаляются в той же операции.
6. `platform-eventsourcing` не импортирует `com.photon.pii.*` (ArchUnit).
7. Ни один лог/toString не содержит плейнтекста PII-полей (тест на `EncryptedField.toString()` + код-ревью).

## 4. Гэп-анализ («есть → должно»)

| # | Есть (evidence) | Должно быть | Куда |
|---|---|---|---|
| 1 | `EventRepository.appendEvent` пишет payload как есть (`objectMapper.writeValueAsString(event)`) | PII-поля шифруются DEK субъекта; в JSON_DATA — конверты | Фазы 2–3 |
| 2 | Маппер движка — Boot primary; fallback `eventSourcingObjectMapper` не знает о JacksonModule-бинах | fallback-маппер подмешивает `JacksonModule`-бины; PII-модуль регистрирует свой | Фазы 0, 2 |
| 3 | У движка нет хука «после append внутри транзакции» | `EventAppendListener` в `AggregateStore.save` | Фаза 0 |
| 4 | PII в логе есть уже сейчас: `AuditCommandInterceptor` → `ActorSnapshot(email, displayName)` плейнтекстом в METADATA | метаданные актора шифруются тем же механизмом; legacy-строки — redaction + счётчик в отчёте | Фаза 9 (🔴 #2) |
| 5 | `AggregateStore.maybeSnapshot` → `writeValueAsString(aggregate)` — состояние может нести плейнтекст | правило «состояние хранит EncryptedField VO» + удаление снапшотов затронутых агрегатов при эразации | Фазы 2 (канон), 5 |
| 6 | Нет хранилища ключей; PHP хранил сырые DEK | DEK, завёрнутый Master Key (envelope), в `pii_subject_key`; SPI провайдера мастер-ключа | Фаза 3 |
| 7 | Нет индекса «субъект → события» (PHP: `photon_pii_subject_event_links`) | `pii_subject_event_index`, наполняется в транзакции append | Фазы 0, 4 |
| 8 | Нет сервиса/API эразации и экспорта | `PiiErasureService` + `PiiController` + compliance-отчёт | Фазы 6–8 |
| 9 | Нет marker-события эразации в логе (PHP: `PiiSubjectErased`) | `PiiErasureLog`-агрегат + `@EventType("photon.pii.subject-erased")` + namespace-резервация `pii` | Фаза 5 |
| 10 | Read-модели (проекции) могут держать плейнтекст PII в колонках; проекторы не знают о shredded | SPI `PiiReadModelScrubber` + контракт проектора «isShredded → tombstone-строка» | Фаза 6 |
| 11 | Нет KMS-интеграции для ключей (в стеке есть AWS SDK для S3) | `KmsMasterKeyProvider` под `photon.pii.master-key.provider=kms` | Фаза 3 (🔴 #1) |

## 5. Дорожная карта

Все фазы — в порядке жёстких зависимостей; фазы 0–2 разблокируют всё остальное. Каждая фаза
заканчивается зелёным `./gradlew build` (Testcontainers) и исполняемым live-proof.

### Фаза 0: Сеam'ы движка (`platform-eventsourcing`)
- Цель: движок получает два маленьких extension point'а, PII-модулю не нужно трогать SQL/маппер движка.
- Шаги:
  1. `EventAppendListener` (интерфейс в `platform-eventsourcing/.../repository/` или `gateway/`): `fun afterAppend(event: Event, stored: EventWithId<Event>)`; вызов из `AggregateStore.save` после каждого `eventRepository.appendEvent(...)` (строка `appended += eventRepository.appendEvent(...)` в `AggregateStore.save`), коллекция через `ObjectProvider<EventAppendListener>` в конструкторе (по образцу `interceptors` в `CommandGateway`); пустой список = нулевое поведение.
  2. Fallback-маппер: `EventSourcingAutoConfiguration.eventSourcingObjectMapper` принимает `ObjectProvider<tools.jackson.databind.JacksonModule>` и подмешивает в `JsonMapper.builder().addModule(...)`.
- Тесты: engine-интеграционный тест «listener видит (event, EventWithId) в транзакции append; при откате транзакции listener-эффект откатывается вместе» (Testcontainers, образец `CommandMetadataIntegrationTest`); тест fallback-маппера с JacksonModule-бином.
- Live proof: `./gradlew :platform-eventsourcing:test --tests "*AppendListener*"` зелёный; падение-инъекция: listener бросает → команда не коммитится (assert).
- Риски: совместимость с OCC-retry (listener вызывается только при реальном append — redelivery с idempotency-ключом не дублирует); не трогает `readEventsAfterCheckpoint`/`pg_snapshot_xmin`.

### Фаза 1: Каркас `platform-pii`
- Шаги:
  1. `settings.gradle.kts` — `include("platform-pii")`; `bootstrap/build.gradle.kts` — `implementation(project(":platform-pii"))` (composition root = список, как у остальных platform-*).
  2. `platform-pii/build.gradle.kts` по образцу `modules/seo/build.gradle.kts` (плагин `photon.spring-library`; api на `:photon-core`; impl на `:platform-eventsourcing`, `:platform-tenancy`, `:platform-persistence`, `:platform-web`; test-зависимости как в seo + `testFixtures(project(":platform-tenancy"))` для `withTenants{}`).
  3. `PiiProperties` (`photon.pii.*`), `PiiAutoConfiguration`, `META-INF/spring/...AutoConfiguration.imports`; `KeyNamespaceReservation(namespace = "pii", owner = "platform-pii")`; `TenantModuleMigrations(module = "pii", locations = ["classpath:db/migration/tenant/pii"])`.
- Тесты: пустой контекст-тест (стартер поднимается на голом контексте с DataSource, не падает); ArchUnit-стена «platform-pii не заходит в `.internal` чужих модулей» (образец `DomainInternalEncapsulationArchTest`).
- Live proof: `./gradlew :platform-pii:test` зелёный; boot приложения с модулем на classpath → в `/actuator/health/liveness` 200, в логе старта — namespace-резервация `pii` без конфликтов (`HandlerRegistry` не падает).

### Фаза 2: `EncryptedField<T>` + AEAD-кодек + Jackson-модуль
- Шаги:
  1. `EncryptedField<T>` (VO): `of(value, subject)`, `reveal()`, `isShredded()`, `subject()`, безопасный `toString()`, `PiiKeyDestroyedException`, `PiiCiphertextCorruptedException` (образец `error/Exceptions.kt` движка — наследуют `RuntimeException`, в GlobalErrorHandler дают 422/409).
  2. `PiiAead` (JDK AES-256-GCM, 12B nonce, AAD `subject::propertyName`), конверт `{"__photon_pii__":true,"v":1,"subject":"…","nonce":"…","ciphertext":"…"}` / shredded `{"__photon_pii__":true,"subject":"…","shredded":true}` (маркер — как PHP `ENVELOPE_MARKER`).
  3. `PiiJacksonModule` + `@Bean` (Boot сам ставит на primary-маппер — п. 2.6); сериализатор: keystore-провайдер обязателен (🔴 #3); десериализатор: key жив → decrypt (AAD-проверка), нет ключа → shredded, битый конверт/тег → `PiiCiphertextCorruptedException`.
  4. Канон состояния агрегата: PII-поля копируются в состояние как `EncryptedField` VO (никакого `reveal()` в `@EventSourcingHandler`); документируется в reference-доке.
- Тесты: round-trip «шифр → дешифр»; AAD-расхождение (поле переименовано) → fail-closed; ключ уничтожен → shredded + `reveal()` бросает; `toString()` не содержит плейнтекст; конверт проходит upcaster как непрозрачная нода (тест с реальным `UpcasterChain`).
- Live proof: юнит-тест сериализации через маппер с модулем: JSON в БД не содержит плейнтекста (`grep` по JSON_DATA в тесте), содержит `__photon_pii__`.
- Риски: переименование PII-поля события = breaking (AAD) — фиксируется в отчёте изменений и в анти-скоупе; добавление `EncryptedField` в существующее событие = breaking (нужен upcaster + key reissue — документируется, как ADR-0005).

### Фаза 3: `PiiKeyStore` + Master Key envelope + миграция `pii_subject_key`
- Шаги:
  1. Миграция `db/migration/tenant/pii/V1__pii_subject_key.sql` (схема в 3.3).
  2. `MasterKeyProvider` (SPI) + `EnvMasterKeyProvider` (base64 env var, 32B; отсутствие/короткий → fail boot) + `KmsMasterKeyProvider` (AWS SDK, `photon.pii.master-key.provider=kms`, `@ConditionalOnProperty`; шифрует DEK в KMS — вызов на каждый getOrCreate, документированная цена).
  3. `PiiKeyStore` + `JdbcPiiKeyStore` (NamedParameterJdbcTemplate): wrap DEK мастер-ключом (AES-GCM, AAD=subject, wrap_version=1, master_key_id в строке); `get` → unwrap; `destroy` = UPDATE `key_wrap=NULL, destroyed_at=now()` (идемпотентен, строка не удаляется); `create` на destroyed → `PiiKeyDestroyedException` (never resurrect — контракт `KeyVaultDriver` из PHP); `getOrCreate` c `INSERT … ON CONFLICT DO NOTHING` + повторное чтение (как `DatabaseKeyVaultDriver.create` с `lockForUpdate`).
- Тесты: wrap/unwrap round-trip; destroy → get=null, isDestroyed=true, create бросает, повторный destroy no-op; повреждённый key_wrap → corrupted-исключение; KMS-провайдер — контракт-тест с фейковым клиентом (не мок в проде-пути, тест-дублёр KMS на Testcontainers-уровне: LocalStack не нужен — интерфейс AWS SDK стаб-клиент).
- Live proof: `./gradlew :platform-pii:test --tests "*PiiKeyStore*"`; в Testcontainers-Postgres: `SELECT key_wrap FROM pii_subject_key` — непустой BYTEA, нигде нет сырого DEK; уничтожение → `key_wrap IS NULL`.
- Риски: цена KMS (network call на каждое событие с PII) — документируется; мастер-ключ ротация — вне скоупа (анти-скоуп).

### Фаза 4: `pii_subject_event_index` + `PiiSubjectIndex` + `PiiIndexAppendListener`
- Шаги:
  1. Миграция `V2__pii_subject_event_index.sql` (схема в 3.3).
  2. `PiiSubjectIndex` (upsert; `eventsFor(subject, offset, limit)`; `fieldsFor(subject, eventId)`).
  3. `PiiIndexAppendListener : EventAppendListener` — кэш рефлексии по классу события (поля типа `EncryptedField`, включая наследуемые — как `HandlerRegistry` собирает MethodHandle'ы), строка на каждое поле с `subject()`; плюс поля `stored.metadata.actor` (фаза 9 — тут закладывается точка расширения: `piiIndexable(Event, EventMetadata): List<IndexedField>`).
  4. Регистрация бина в `PiiAutoConfiguration`.
- Тесты: append события с 2 PII-полями → 2 строки индекса в той же транзакции; откат команды → строки индекса откатываются; redelivery с idempotency-ключом → дублей нет (unique-констрейнт + ON CONFLICT DO NOTHING); событие без PII → ноль строк.
- Live proof: Testcontainers-тест через `withTenants{}` (testFixtures platform-tenancy) — команда через `CommandGateway` → `SELECT count(*) FROM pii_subject_event_index WHERE subject=:s` = ожидаемому числу полей; `ROLLBACK`-сценарий — 0.
- Риски: рефлексия по data class'ам с generic'ами (`EncryptedField<String>`) — проверка на erasure типов (тест с generic-полями).

### Фаза 5: `PiiErasureLog`-агрегат + marker-событие + удаление снапшотов
- Шаги:
  1. `PiiSubjectErased` (`@EventType("photon.pii.subject-erased")`, поля: subject, erasedAt, erasedEvents, erasedFieldsSummary), `RequestSubjectErasure` (`@AggregateId`), `PiiErasureLog : AggregateRoot` (creation-handler + no-op guard «уже стёрт → ничего не применять»).
  2. `PiiSnapshotEraser` — по `(aggregate_id, aggregate_type)` из индекса: `DELETE FROM ES_AGGREGATE_SNAPSHOT WHERE AGGREGATE_ID = :id` (через `AggregateRepository`-подобный jOOQ/NamedParameterJdbcTemplate; ES_AGGREGATE_SNAPSHOT мутируем — D-004 не нарушен).
  3. Idempotency: `CommandGateway.send(command, idempotencyKey = "pii:erase:" + subject)`.
- Тесты: первая эразация применяет событие; вторая — no-op (версия агрегата не двигается); снапшот удалён; load после эразации перестраивает агрегат из событий (shredded-поля в состоянии).
- Live proof: интеграционный тест: агрегат со снапшотом (nth-event=2) → эразация → `SELECT count(*) FROM ES_AGGREGATE_SNAPSHOT WHERE AGGREGATE_ID=:id` = 0 → `load()` зелёный.
- Риски: marker-агрегат пишет событие в тот же tenant-лог — это PII? Нет (только subject id + счётчики); subject id — уже не PII сам по себе (это ключ).

### Фаза 6: `PiiErasureService` + compliance-отчёт + `PiiReadModelScrubber` SPI
- Шаги:
  1. `PiiErasureService.erase(subject)` — порядок шагов 1–6 из 3.2 (destroy → index-lookup → snapshot-erase → marker → scrubbers → отчёт); bounded-батчи по индексу (образец `ProjectionReplayer` — страничные транзакции, не один гигантский проход).
  2. `PiiReadModelScrubber` SPI + коллекция через `ObjectProvider`; первая реализация-образец в тестах (read-модель с колонкой email → NULL); контракт: идемпотентен, отчёт `{readModel, rowsAffected}`.
  3. `EraseReport` (data class: subject, keyDestroyedAt, events[], snapshotsDropped, scrubbers[], legacyPlaintextCount, alreadyErased) — отдаётся наружу и (кратко) в metadata marker-события.
  4. Legacy-метаданные: SQL-счётчик строк `ES_EVENT.METADATA ->> 'actor' LIKE '%email%' AND actor.id = :subject` (плейнтекст-эра довнедрения фазы 9) — попадает в отчёт как `legacyPlaintextCount` (см. 🔴 #2 и фазу 9, шаг 4).
- Тесты: полный цикл эразации (index→destroy→snapshot→marker→scrub) в одном Testcontainers-тесте; двойная эразация; scrubber-исключение → отчёт с failed-статусом скраббера, ключ уже уничтожен (необратимость не зависит от scrubber'ов).
- Live proof: тест-сценарий «записать событие с PII → эразировать → событие читается со shredded → read-модель NULL → отчёт содержит все секции».
- Риски: порядок destroy-первым означает, что при сбое после шага 1 данные уже невосстановимы — это и есть требование GDPR (необратимость важнее атомарности); документировать.

### Фаза 7: `PiiController` (export + erasure) + авторизация
- Шаги:
  1. `PiiController` (`/api/pii/v1`): `POST /subjects/{subjectId}/erasure`, `GET /subjects/{subjectId}/export`; валидация subject (non-blank, 422), ошибки через `GlobalErrorHandler` (`platform-web/.../GlobalErrorHandler.kt`).
  2. Авторизация: `ActorResolver` + `AuthorizationPolicy.permit(actor, "pii:erase", subject)` / `"pii:export"` — fail-closed; SERVICE и tenant-matched admin (роли из `HostAuthorizationPolicy.DEFAULT_ADMIN_ROLES`); без bound-tenant → 403.
  3. Tenant-скоуп: всё через routing DataSource (`TenantContext`) — как `AuditStore`; никакого доступа вне tenant.
- Тесты: MockMvc: 401/403 (аноним/чужой tenant), 422 (пустой subject), 200 эразация, 410 экспорт стёртого, 404 неизвестный субъект.
- Live proof: `./gradlew :platform-pii:test --tests "*PiiControllerMvc*"`; вручную `curl -H 'Host: photon.ln' -X POST http://localhost:8080/api/pii/v1/subjects/demo-1/erasure` (dev-профиль) → 200 с отчётом; повторно → `already_erased`.
- Риски: dev-permitAll в security (`SecurityAutoConfiguration` dev-профиль) — полагаемся на контроллерную проверку политики; это же поведение в проде (JWT) — двойная защита.

### Фаза 8: `PiiExportService` (GDPR-экспорт)
- Шаги:
  1. `PiiExportService.export(subject)` — index-lookup → jOOQ-чтение `ES_EVENT` по event_id (батчи) → `treeToValue` через маппер с PII-модулем → сборка `ExportEnvelope {subject, exportedAt, events: [{eventId, eventType, fields: {field: value|{shredded:true}}}]}`; поля ДРУГИХ субъектов в том же событии — маска (`{"redacted":true}`), никогда не плейнтекст.
  2. Стёртый субъект → `410 Gone {erasedAt}`; пагинация `?offset&limit`, верхний предел размера ответа.
  3. Метод чтения `readEventsByIds(ids)` — в `PiiExportService` через jOOQ (прецедент `AuditStore`), НЕ через `EventRepository` (тот per-aggregate).
- Тесты: экспорт живого субъекта (плейнтекст только его полей); мульти-субъектное событие (маска чужих); экспорт стёртого = 410; пагинация не дублирует/не теряет строки.
- Live proof: тест-сценарий «экспорт до эразации содержит email; после — 410»; ручной curl в dev: `GET /api/pii/v1/subjects/demo-1/export`.

### Фаза 9: PII в метаданных актора (первый РЕАЛЬНЫЙ источник PII в логе) — 🔴 #2
- Шаги:
  1. `EventMetadata.ActorSnapshot.email`/`displayName` → `EncryptedField<String>` (subject = `actor.id`); сериализация метаданных в `EventRepository.appendEvent` (`objectMapper.writeValueAsString(it)`) автоматически шифрует.
  2. Legacy-tolerant десериализатор для этих полей: строка (старый формат) → `EncryptedField` с флагом `legacyPlaintext` (reveal работает, но поле помечается); конверт → обычный путь; ни одного падения `AuditStore` (его `runCatching` остаётся как страховка, но не должен срабатывать на legacy).
  3. `PiiIndexAppendListener`: индексация `metadata.actor` PII (subject = actor.id, field = `metadata.actor.email` и т.п.) — эразация актора покрывает и метаданные.
  4. Read-side redaction для legacy-строк: при экспорте/аудите, если `PiiKeyStore.isDestroyed(subject)` — legacy-плейнтекст актора в ответе заменяется на `{shredded:true}` (не раскомпрометировать удалённые данные). `legacyPlaintextCount` в отчёте эразации.
  5. Миграция-не нужна (схема та же JSONB-колонка); счётчик-скан в фазе 6 уже готов.
- Тесты: новое событие → METADATA в БД без плейнтекста email; старое событие (fixture с плейнтекст-metadata) → десериализуется, аудит показывает актора; после эразации актора → shredded в аудите + redaction legacy; `AuditStore.query` не падает ни в одном случае.
- Live proof: Testcontainers-тест round-trip «команда под актором → JSON_DATA.METADATA не содержит email; после destroy → audit-ответ без email».
- Риски: breaking change формата METADATA (старые строки читаются через legacy-путь); audit-фильтр по `actorId` (in-memory в `AuditStore`) работает по `actor.id` — не затронут.

### Фаза 10: Образцовый потребитель + e2e live proof + документация
- Шаги:
  1. Демо-агрегат `SamplePii` (в main, `@ConditionalOnProperty("photon.pii.sample-enabled")`, default false; dev-оверлей `application-dev.yml` включает) — событие с `EncryptedField` полями; **прод ничего не получает**.
  2. `new/e2e/runtime-checklist.sh` — новые проверки: create sample-субъекта через API → export содержит email → erasure → export 410 → повторная erasure `already_erased` (по образцу существующих 111 проверок; в dev-профиле).
  3. Docs: `new/kotlin/docs/reference/pii-and-erasure.md` (включая глоссарий терминов контекста PII: DEK, Master Key, crypto-shredding, tombstone, shredded, wrap-версия, legacy-plaintext) — по правилу «каждый новый термин → шаг глоссария»; регистрация flow `pii-erasure-and-export` в `doc/flows/INDEX.md` (stub → mapped, шаблон `_TEMPLATE.md` + verifier `doc/traceability/check-flow-docs.sh`); обновление `SMART_GAPS.md` (P0 → built); решения из 🔴 — файлами в `doc/decisions/` (или `new/docs/decisions/`, если решение только про new-сторону).
- Live proof: `KEYCLOAK=0 ./run.sh --fresh --check` (или KEYCLOAK=1) — весь чеклист зелёный, включая новые PII-проверки; `bash doc/traceability/check-flow-docs.sh` — exit 0.
- Риски: чеклист растёт — держать новые проверки в dev-профиле (никакой prod-зависимости от sample).

### Фаза 11: Инвариантные и архитектурные тесты
- Шаги:
  1. ArchUnit: `platform-eventsourcing` (и `platform-web`, `photon-core`) не импортируют `com.photon.pii.*`; platform-pii не трогает `.internal` чужих модулей (образец `DomainInternalEncapsulationArchTest`).
  2. Cross-tenant тест через `withTenants{}`: субъект в tenant A не виден и не стирается из tenant B; эразация в A не влияет на B.
  3. Тест-канон снапшотов: состояние агрегата с PII-полем → снапшот не содержит плейнтекста (grep по JSON); после эразации → снапшот удалён, load перестраивается.
  4. Тест «эразация не мутирует ES_EVENT» (нет UPDATE/DELETE по ES_EVENT — триггерный счётчик или permission-тест).
  5. Upcaster + конверт: upcaster, переносящий PII-поле, сохраняет конверт целым.
- Live proof: `./gradlew build` (весь репозиторий) зелёный — все ModularityTests + ArchUnit + Testcontainers; счётчик тестов зафиксировать до/после.
- Риски: ArchUnit-правила ломают будущие модули, лезущие в pii — это и есть цель (fail-fast).

## 6. 🔴 РЕШЕНИЯ ТРЕБУЮТСЯ

### 🔴 #1 Источник Master Key (envelope encryption)
- **Что не так:** PHP хранил сырые DEK в БД (`DatabaseKeyVaultDriver` → `key_material` base64); директива задачи — DEK, завёрнутый кластерным Master Key. Мастер-ключ где-то должен жить: переменная окружения (просто, но ключ в конфиге/истории) или KMS (AWS SDK 2.46.21 уже в стеке — `platform-storage` использует его для S3). Отсутствие ключа сейчас ничем не гейтится — PII-механизма просто нет, и молчаливый деградационный путь (писать плейнтекст, как это делал PHP-сериализатор без keystore: `Serializer.php` → `encryptForPayload`: `if ($this->piiKeyStore === null || $subject === null) return $field->toArray();`) противоречит правилу проекта fail-closed.
- **Чем мешает плану:** фазы 2–8 (шифрование, хранилище, эразация) невозможны без определённого источника ключа; фаза 3 строит `MasterKeyProvider` SPI.
- **Варианты:**
  - (A) Env-провайдер по умолчанию + KMS-провайдер под `photon.pii.master-key.provider=kms`, отсутствие ключа = отказ старта модуля (fail boot) — рекомендую: dev работает из коробки (env var), прод выбирает KMS; fail-closed по правилу проекта.
  - (B) Только env-переменная, KMS отложить — цена: прод без KMS-интеграции, ключ в окружении (приемлемо для v1, но «потом» обычно не наступает).
  - (C) Только KMS — цена: dev-стенд без AWS не поднимется; плохо.
- **Если (B) или (C):** зафиксировать решением в `new/docs/decisions/`.

### 🔴 #2 PII актора в `ES_EVENT.METADATA` (email/displayName плейнтекстом)
- **Что не так:** `AuditCommandInterceptor` (`modules/auth-identity/.../internal/AuditCommandInterceptor.kt`, `ctx.actor = EventMetadata.ActorSnapshot(..., displayName = actor.displayName, email = actor.email)`) пишет email/displayName **плейнтекстом** в METADATA каждого события. Шифрование payload-полей (`EncryptedField`) этот канал НЕ покрывает: эразация субъекта-актора оставит его email в логе навсегда — это прямое нарушение GDPR-цели системы. Плюс `AuditStore` (`platform-audit/.../internal/AuditStore.kt`) читает эти поля и отдаёт их в аудит-UI.
- **Чем мешает плану:** без решения фаза 9 бессмысленна или неполна; «система эразации» с дырой в метаданных — это система, которая не выполняет свою единственную функцию.
- **Варианты:**
  - (A) Шифровать `ActorSnapshot.email`/`displayName` как `EncryptedField` (subject = actor.id) + legacy-tolerant десериализатор для старых плейнтекст-строк + read-side redaction + `legacyPlaintextCount` в отчёте — рекомендую: единственный вариант, при котором эразация актора реально стирает его данные; legacy-строки честно перечисляются в compliance-отчёте (переписать их нельзя — лог immutable).
  - (B) Оставить плейнтекст, маскировать только на экспорте — цена: персональные данные акторов остаются в логе навсегда; право на забвение не выполнено для самого массового канала PII (каждый командный write).
  - (C) Убрать email/displayName из `ActorSnapshot` — цена: ломается аудит-UX (имя/email актора в аудите), меняется контракт метаданных, старые строки всё равно содержат плейнтекст.
- **Если (B) или (C):** зафиксировать решением в `doc/decisions/` (решение уровня всего репозитория — оба имплементации затрагивает).

### 🔴 #3 Поведение сериализатора при отсутствии keystore
- **Что не так:** PHP-сериализатор без keystore пишет PII **плейнтекст-конверт** (`Serializer.php` → `encryptForPayload`: `if ($this->piiKeyStore === null || $subject === null) return $field->toArray();` — то есть `{__photon_pii__: true, plaintext: ...}`). Правило проекта: fail-closed; молчаливый плейнтекст в «безопасном» конверте — ловушка (данные выглядят зашифрованными, а на деле открыты).
- **Чем мешает плану:** определяет фазу 2 (сериализатор) и инвариант 7; в полном приложении keystore всегда есть, но bare-контексты (тесты движка, будущие модули без pii) могут его не иметь.
- **Варианты:**
  - (A) Fail-closed: сериализация `EncryptedField` без keystore/ключевого материала бросает `PiiKeyNotConfiguredException` (422/конфиг-ошибка) — рекомендую: невозможен «тихий плейнтекст»; ошибка видна на первом же тесте потребителя.
  - (B) Плейнтекст-конверт как в PHP (round-trip режим) — цена: риск незаметного плейнтекста в проде; конверт обязан иметь явный маркер `plaintext: true` и предупреждение в лог.
- **Если (B):** зафиксировать решением в `new/docs/decisions/` с обоснованием (нужен реальный сценарий round-trip без keystore).

### 🔴 #4 Куда писать marker-событие `PiiSubjectErased`
- **Что не так:** PHP аппендил marker в поток агрегата затронутого события (`PiiEraseCommand.appendOrReuseMarker` → `eventStore->append($marker, $aggregateType, $aggregateId)`) с dedupe-таблицей. В новом движке `AggregateStore.save` аппендит только через агрегат (OCC CAS `checkAndUpdateAggregateVersion`, контигвити версий — инвариант движка, `AggregateStore.save`); «сырой» INSERT в `ES_EVENT` мимо агрегата сломает `UNIQUE(AGGREGATE_ID, VERSION)` и OCC-гарантии. Marker нужен для аудит-следа эразации и для проекторов.
- **Чем мешает плану:** фаза 5 (маркер) — без решения либо нарушается инвариант движка, либо теряется аудит-след.
- **Варианты:**
  - (A) Отдельный ES-агрегат `PiiErasureLog` (aggregateId = subject), команда `RequestSubjectErasure` с `idempotencyKey = "pii:erase:"+subject` и no-op guard — рекомендую: полностью в рамках движка (OCC, idempotency, replay), dedupe-таблица не нужна (уникальность даёт ES_AGGREGATE + no-op guard), история эразаций воспроизводима из лога.
  - (B) Прямой INSERT в `ES_EVENT` мимо агрегата с ручным `SELECT max(version)+1` под advisory lock — цена: дублирует OCC-механику движка, рискует порвать контигвити и инвариант `UNIQUE(AGGREGATE_ID, VERSION)`; не рекомендую.
  - (C) Обычная jOOQ-таблица маркеров вместо события — цена: аудит-след эразации вне лога (против духа append-only истории) и вне replay/проекций.
- **Если (B) или (C):** зафиксировать решением в `doc/decisions/`.

### 🔴 #5 Первый реальный потребитель
- **Что не так:** в `new/kotlin` **нет ни одного ES-агрегата с PII-полями**: `modules/auth-identity` использует движок только на уровне interceptor'ов (`AuthorizationCommandInterceptor`, `AuditCommandInterceptor` — grep по `@Aggregate`/`AggregateRoot` в его main пуст); единственный реальный PII в логе сегодня — акторские email в METADATA (🔴 #2). Значит «перевести первое событие на `EncryptedField`» сегодня нечего, кроме метаданных.
- **Чем мешает плану:** фазы 2–8 строят механизм, который до первого потребителя не даёт user-visible результата; live-proof (фаза 10) требует образца.
- **Варианты:**
  - (A) Механизм + демо-агрегат `SamplePii` под dev-профилем (prod не загрязняется) + **первый реальный потребитель = метаданные актора (фаза 9)** — рекомендую: честно покрывает реальный источник PII, который уже есть; демо даёт исполняемый live-proof; конверсия будущих доменных событий — отдельные задачи по этому же плану (готовый рецепт).
  - (B) Спроектировать и завести первый ES-агрегат end-user в `auth-identity` прямо сейчас (расширение скоупа за пределы PII-системы) — цена: фаза на весь жизненный цикл агрегата (команды/события/проекции), месяцы скоупа ради демонстрации.
  - (C) Никакого демо: только библиотека + тесты — цена: live-proof по правилам проекта (исполняемый user-visible критерий) невозможен, чеклист не расширяется.
- **Если (B) или (C):** зафиксировать решением в `doc/plans/` или `new/docs/decisions/`.

## 7. Анти-скоуп (сознательно НЕ делаем)

- **Backfill старых строк:** pre-adoption события не содержат конвертов — индексировать и шифровать нечего; legacy-метаданные не перезаписываются (лог immutable) — только redaction на чтении + счётчик в отчёте. Единственный допустимый способ «починить» старые строки — глобальный ключ-реенкрипт, который требует мутации лога: запрещён D-004.
- **Вращение/ротация ключей** (re-keying по расписанию, перешифровка конвертов): отдельная система; здесь только документируется, что добавление `EncryptedField` в существующее событие = breaking (upcaster + key reissue стратегия, как ADR-0005).
- **Vault / аппаратные HSM:** только SPI `MasterKeyProvider` + AWS KMS (уже в стеке). HashiCorp Vault — не в стеке, не добавляем.
- **UI эразации (studio/админка):** только REST API `/api/pii/v1`; frontend-кнопки — отдельная задача после стабилизации API.
- **Cross-tenant глобальный реестр субъектов и GDPR-автоматизация** (запросы от субъектов к платформе, верификация личности субъекта): субъекты tenant-локализованы (per-tenant БД), личность субъекта подтверждает tenant-админ.
- **Эразация целого tenant:** существует (`DROP DATABASE` в tenancy-provisioning); per-subject — этот план.
- **Архив/партиционирование лога и GC:** отдельный P1 (SMART_GAPS строка 4), не пересекается.
- **Кэш DEK** (perf-оптимизация): сознательно отсутствует — cross-tenant bleed риск и сложность эвикции при destroy.

## 8. Открытые вопросы

1. **Противоречие источников (зафиксировано):** задание называет маппер движка «bean named `eventSourcingObjectMapper`»; фактически в полном приложении бин подавлен `@ConditionalOnMissingBean(ObjectMapper::class)` (`EventSourcingAutoConfiguration.eventSourcingObjectMapper`) и работает Boot primary `jacksonJsonMapper`. План исходит из факта; если задание имело в виду «маппер, которым движок сериализует» — это он и есть, но регистрация PII-модуля идёт через Boot-механизм (2.6), а не через этот бин.
2. **Namespace `pii`:** свободен ли префикс в `KeyNamespaceRegistry` (существующие резервации: `photon-system` от site и др.) — проверить при реализации фазы 1 (`HandlerRegistry` fail-fast на дубликатах подскажет).
3. **Субъект как ключ:** subject id — произвольная строка (UUID? email?); для `PiiErasureLog` aggregateId = UUID-тип в движке (`AggregateRoot.aggregateId: UUID`) — для строковых субъектов нужен стабильный UUID-хеш (namespace-конвертация, напр. UUID.nameUUIDFromBytes) — подтвердить на фазе 5, задокументировать (детерминированный, необратимый).
4. **Аудит «кто стёр»:** marker-событие пишется через `CommandGateway` → `AuditCommandInterceptor` пополнит metadata (актор-инициатор) — хорошо; но metadata актора шифруется (фаза 9) — актор-инициатор эразации, возможно, сам субъект? Порядок «destroy → marker» означает, что metadata marker-события (актор) пишется уже после уничтожения ключа инициатора, если инициатор = субъект: дешифровка его metadata невозможна → аудит покажет shredded актора — приемлемо, но задокументировать.
5. **Проекторы и replay после эразации:** проектор, читающий shredded-поле, обязан писать tombstone-строку (контракт из ADR-0005); для существующих проекций без этого контракта нужен аудит каждого `@EventHandler` (фаза 6/11) — список затронутых проекций собрать при первом потребителе.
6. **KMS-цена:** `KmsMasterKeyProvider` делает сетевой вызов на каждый getOrCreate DEK — для высокочастотных PII-событий потребуется DEK-кэш в обёрнутом виде (зашифрованный DEK кэшируется, unwrap только при destroy-проверке?) — оставлено за скоупом, но упомянуто, чтобы не удивляться латентности.

## Приложения

- Поведенческий референс: `old/pkg/php/photon-foundation/photon/docs/adr/0005-pii-crypto-shredding.md`, `old/pkg/php/photon-foundation/photon/src/VersionedState/Pii/*`, `old/pkg/php/photon-foundation/photon/src/Commands/PiiEraseCommand.php`.
- Контракты: `new/docs/decisions/D-004-event-sourcing-engine-schema.md`, `new/kotlin/docs/SMART_GAPS.md` (P0, строка 3), `new/kotlin/docs/architecture/STACK.md` (Jackson 3 / Boot 4.1 / AWS SDK).
