# Photon — versioned state: архитектура хранения, истории и публикации

Статус: дизайн-док. Записаны все обсуждения, без разделения на «сейчас/потом» —
ниже описан целевой максимально-богатый вариант плюс trade-off'ы. Приоритезация
делается отдельно при планировании работ.

Связанные документы:
- [versioned-state-plan.md](versioned-state-plan.md) — план реализации (что и за чем делать)
- [Competitiveness.md](Competitiveness.md) — конкурентный обзор, Tier 1.4 «Revision history (Sanity)»
- [photon-state-refactor.md](photon-state-refactor.md) — рефакторинг state-machine
  логики, не про versioning, но имеет общий вектор «сделать переходы явными»

---

## 1. Что есть сейчас

### 1.1 Profile revisions — Git-like система

В `pkg/php/photon-foundation/photon-profiles/` сделана полноценная DAG-модель:

- Таблицы: `photon_profiles`, `photon_profile_branches`, `photon_profile_revisions`,
  `photon_profile_audits`, `photon_profile_activations`, `photon_workspace_values`
- Branches с `head_revision_id`, `created_from_revision_id`, `is_locked`,
  `direct_write_policy`
- Revisions — content-addressed (`tree_hash` SHA1), `parents` массив (поддерживает
  merge), `tree` JSONB как whole-workspace snapshot
- Optimistic concurrency через `expectedHeadRevisionId`
- Отдельный `photon_profile_audits` — event-based аудит (event, actor, payload)
- `WebsiteProfileVersionedRepositoryHydrator` использует core-package
  `pkg/php/versioned-state` (правильная архитектурная декомпозиция)

Это **зрелая часть кодовой базы**. DAG-семантика реализована корректно, мало
кто из конкурентов так умеет (Sanity делает попроще — линейные версии).

### 1.2 Что не покрыто

| Сущность | Revisions | Audit | Drafts |
|---|---|---|---|
| Profiles | ✓ DAG | ✓ | через branches |
| Documents (pages внутри workspace) | через profile snapshot | через profile | через profile |
| Site settings | ✗ | ✗ | ✗ |
| Locales | ✗ | ✗ | ✗ |
| Template catalog | ✗ | ✗ | ✗ |
| Publications | ✗ | ✗ | ✗ |
| Commerce catalog (products, orders) | ✗ | ✗ | ✗ |

### 1.3 Client-side draft state

`contentRevision` в `photon-store.ts` — счётчик мутаций, **не персистится на сервер**.
Используется для:
- Optimistic UI: `hasUnsavedChanges = contentRevision !== lastSavedRevision`
- Триггер autosave
- Сравнение драфта в IDB с серверным состоянием при reload

Это **отдельный слой** от persistent revisions.

---

## 2. Вывод: «revisions для всего» через один механизм — неправильно

Sanity это понимает. Builder понимает. Git был для одного типа данных (исходники);
попытки применить Git к чему попало (ГитХаб для дизайна, гит для базы) проваливаются.

Photon уже наступил на правильную развилку — DAG для контента. Вопрос: где ещё
нужен DAG, а где что-то проще, и **где всё это объединяется одной foundation
абстракцией**.

### 2.1 Классификация сущностей по change-pattern

| Тип | Примеры | Что нужно |
|---|---|---|
| **Authored content** — высокая креативность, multi-user, ошибки случаются | profiles (page tree), publications, юзерские форки шаблонов | Full revisions с restore, диффом, optionally branches |
| **Configuration** — редко меняется, system-level | site_settings, locales, auth providers | Linear versions + audit (последние N + кто менял) |
| **Reference data** — read-only, приходит извне | template catalog, block manifests, color schemes | Версия не нужна (версионируется источником: npm semver, kit version). Нужна запись активной версии |
| **Transactional data** — append-only state machine | orders, payments, cart sessions, logins | Event log / audit. Откатить order бессмысленно — записывают transitions |
| **Master data** — user-input с бизнес-смыслом | products, customer accounts | Versions с publish workflow (draft/published) |

---

## 3. Per-item revisions — индустриальный стандарт

Все серьёзные CMS делают отдельную линию ревизий на каждый item (post, product,
page entry, CMS row). Whole-tree DAG — редкость, для контентных items не нужен и
часто вреден.

### 3.1 Как у конкурентов

**Sanity** — самый чистый паттерн:
- У каждого document своя история мутаций (append-only mutation log)
- `_id` + `_rev` (текущая ревизия), история через `transactions` API
- Draft state отдельно от published — оба persisted параллельно
- History panel в Studio: timeline на документ, compare любых двух версий, restore
- Granularity: каждый save = checkpoint

**Payload CMS** — opt-in per collection:
```ts
collection({
  slug: 'products',
  versions: { drafts: true, maxPerDoc: 50 },
})
```
- Drafts + Versions per document
- Autosave создаёт версии автоматически
- maxPerDoc лимит
- Restore через API или admin UI

**Builder.io**:
- Per-content-entry version history
- Visual diff между версиями
- Targeting/variants — отдельная ось от версий

**WordPress** — `wp_revisions`, классика:
- Каждый post имеет свою историю
- Auto-save revisions + manual save revisions
- Built-in compare UI (left/right)
- `WP_POST_REVISIONS` константа — limit
- 20 лет работающий паттерн

**Strapi** — split по тарифам:
- Draft & Publish per entry — free
- Content History (rollback) — Enterprise only

**Webflow CMS** — слабо: site-level backups (whole site), per-CMS-item история
очень ограничена. Это тот самый whole-tree подход — вызывает frustration.

**Contentful** — per-entry snapshots, API для diff, rollback в UI.

**Storyblok** — per-story versions (linear), stages (draft, review, published) per
story.

**Shopify** — products/orders НЕ имеют user-visible revisions:
- Audit log есть (admin actions log)
- Inventory transactions tracked
- «Откатить продукт к версии месяц назад» нельзя — products это transactional
  data, не authored content

### 3.2 Почему per-item — правильно

Контент-редактирование по природе per-item: блогер пишет один пост, менеджер
правит один SKU, маркетолог обновляет одну страницу. Кросс-cutting изменения
(«поменять тему + 3 продукта + nav одним коммитом») — редкий кейс, и для него
используют **deploy/release**, а не content branches.

Whole-tree DAG правильно для:
- Site composition (page tree) — страница это атомарная единица
- Configuration bundles
- Code (Git)

Whole-tree DAG неправильно для:
- Каталога продуктов (1000 SKU независимо)
- Постов блога (каждый редактируется отдельно)
- Customer accounts

---

## 4. Композиция per-item: что одной ревизии не хватит

Per-item revisions решают локальную историю, но не решают:

- **Atomic rollback группы** («откатить каталог на вчера»)
- **Atomic publish группы** («все драфты одновременно»)
- **Point-in-time view** («показать сайт каким он был во вторник»)
- **Reversible bulk operations** («откатить неудачный импорт»)

Для каждой задачи — отдельный примитив. Попытка слить их в один (что делает
текущий profile DAG) приводит к тому, что ни одна задача не решается полностью.

### 4.1 Releases — atomic publish группы

Это «правки в множество частей, держать в draft, потом единовременно опубликовать».

**Sanity Releases** (флагманская новая фича 2024-2025):
- Создаёшь `Release` — named bundle
- Редактируешь документы в контексте релиза — изменения видны только внутри
- Превью показывает «как сайт будет выглядеть после релиза»
- Schedule release for publishing → все документы публикуются атомарно
- Release можно отменить целиком

**Contentful Environments**: каждое environment — форк всего контента. Aliasing
в production. Атомарный switch, дорогой по storage. Для крупных команд.

**Payload (текущий)**: per-document drafts/published, native release-механизма
нет. Слабое место — наверняка добавят с Figma.

**Webflow**: при publish всё staged публикуется одновременно (whole-site).
Селективно нельзя — all or nothing. Простая модель, фрустрирует на больших
сайтах.

**WordPress**: native нет, plugins типа PublishPress дают workflows.

**Sanity Releases — правильная модель**. Атомарный publish без копирования всего
контента, гибче чем environments.

### 4.2 Operations log — reversible bulk-операции

«Откатить каталог после плохого импорта» — другая задача. Не «откатить один
продукт», не «отменить релиз», а «отменить операцию массового изменения».

**Sanity** — Mutations API: bulk import = одна транзакция с N мутациями. Можно
откатить через query «отменить мутации из транзакции X».

**Shopify**: import jobs — first-class entities. Каждый import имеет ID, status,
log. «Revert import» — обратные операции на основе лога.

**Salesforce**: каждая bulk-операция = record в `Bulk_Job__c`. Audit на
изменения per-record + связь с bulk job.

**Datomic, XTDB, Postgres temporal tables**: time-travel queries «as of T».
Restore = bulk update из time-travel snapshot. Мощно, но сложно.

### 4.3 Point-in-time view

Самый редкий кейс, нужен для compliance / debugging.

Способы:
- Time-travel в БД (Postgres temporal tables, event-sourced модель)
- Точечные snapshots коллекций (disaster recovery, не feature)
- Replay операций до момента T (дорого по compute)

Не делать как фичу до явного запроса. Compliance-кейсы покрываются audit log'ом.

---

## 5. DAG vs linear: где правда нужно

### 5.1 DAG отбрасывали слишком быстро в первом приближении

Реальные content-team workflows (writer → editor → designer параллельно) DAG
используют. Branching для review/approve. Cherry-pick селективных изменений
между branch'ами. Это может появиться на B2B-клиентах через год.

### 5.2 Но ставить DAG на каждую сущность — неправильно

Реалистичная модель:
- **Per-page (per-document) линейная история** — каждая страница имеет цепочку
- **Per-item (product, publication) линейная история** — то же самое
- **DAG только на release-уровне** — releases могут вкладываться, иметь
  зависимости («release B применяется только после release A»), внутреннюю
  историю до публикации
- DAG на content items только если появятся настоящие content-team workflows

### 5.3 Текущий profile DAG

Используется как линейная история с одним branch'ем. Branches есть в схеме, но
реально не задействованы. **Не оправдан** для текущих use-case'ов; имеет смысл
переосмыслить как:
- Per-document линейные ревизии
- Profile-level snapshots = «published releases» (не каждый save, а только при
  publish action)
- Workspace = current draft state (auto-saves в IDB), profile-revision =
  published state at point T

---

## 6. Truly correct foundation: Event-Sourced

Один примитив покрывает за раз: revisions, drafts, audit, releases, operations,
time-travel, schema evolution, multi-tenancy, references-with-binding.

### 6.1 Краеугольный камень — события как единственный источник истины

Все мутации записываются как immutable события в append-only log. Текущее
состояние любой сущности — это **fold (проекция) над событиями**.

```
photon_events (
  event_id uuid PRIMARY KEY,
  tenant_id uuid NOT NULL,
  aggregate_type string NOT NULL,    -- 'product', 'page', 'release', 'operation'
  aggregate_id uuid NOT NULL,
  event_type string NOT NULL,         -- 'product.updated', 'release.created', etc
  schema_version int NOT NULL,
  payload jsonb NOT NULL,
  metadata jsonb NOT NULL,            -- {actor, ip, user_agent, source}
  parent_event_id uuid,               -- для composite events
  release_id uuid,                    -- если событие в release context'е
  operation_id uuid,                  -- если событие в bulk operation'е
  effective_at timestamp,             -- valid time (когда факт стал истиной)
  recorded_at timestamp NOT NULL,     -- transaction time (когда мы узнали)

  INDEX (tenant_id, aggregate_type, aggregate_id, recorded_at),
  INDEX (release_id) WHERE release_id IS NOT NULL,
  INDEX (operation_id) WHERE operation_id IS NOT NULL
)
```

Не таблица log'ов — это **источник истины**. Все остальные таблицы (`products`,
`pages`, etc) — материализованные проекции. Их можно стереть и пересобрать из
event-лога.

### 6.2 Что даёт автоматически

| Проблема | Решение из event-sourcing |
|---|---|
| Per-item revisions | События по aggregate_id с recorded_at — это и есть история |
| Drafts | Событие `product.draft_updated` отдельно от `product.published` |
| Audit log | Event log и есть audit log. Не нужна отдельная таблица |
| Bulk operations | Группа событий с одним `operation_id` |
| Releases | Группа событий с одним `release_id`, проекция применяется атомарно |
| Time-travel queries | Replay events до момента T → state at T |
| Undo bulk operation | Append inverse events с тем же operation_id |
| Schema evolution | `schema_version` на событии, projector транслирует версии |
| Bitemporality | `effective_at` ≠ `recorded_at` — scheduled changes из коробки |
| Multi-tenancy | `tenant_id` на каждом событии |
| Cross-entity refs at point-in-time | Replay events до T для всех зависимых сущностей |
| Cherry-pick / merge | Скопировать событие в другой release с другим release_id |

### 6.3 Что не даёт автоматически

- Производительность чтения текущего состояния — нужны материализованные
  проекции
- Snapshots для производительности — для длинных историй периодические
  checkpoint'ы
- CRDT для real-time co-editing — отдельный слой поверх (Yjs)
- Strong consistency cross-aggregate — нужен outbox pattern или sagas

---

## 7. Конкретный data model

### 7.1 Слой 1 — события (источник истины)

`photon_events` (схема выше).

### 7.2 Слой 2 — aggregates (материализованные текущие состояния)

```
products (
  id, tenant_id, sku, name,
  description jsonb,           -- localized
  current_payload jsonb,
  draft_payload jsonb,
  schema_version,
  current_event_id, draft_event_id,
  price numeric(12,2), currency string(3),  -- денормализовано для query
  category_id, inventory int, status enum,
  attributes jsonb,
  deleted_at, created_at, updated_at
)
```

`current_payload` — последняя published версия. `draft_payload` — текущий draft.
Оба производны от событий, восстановимы. Колонки типа `price`, `inventory`
денормализуются для эффективных запросов.

### 7.3 Слой 3 — releases

```
releases (
  id, tenant_id, name, description, status,
  scheduled_for, published_at, parent_release_id,
  created_by, ...
)

release_dependencies (
  release_id, depends_on_release_id
)
```

Контент release'а — события с `release_id = R`, до публикации не применённые к
main projection. При publish — события «промотируются»: `release.published`
event + переписывается `current_event_id` у каждого aggregate.

### 7.4 Слой 4 — operations

```
operations (
  id, tenant_id, kind, status, started_at, completed_at,
  parameters jsonb, parent_operation_id,
  reversible boolean, ...
)
```

События операции хранятся в `photon_events` с `operation_id = O`. Undo — append
inverse events. Иерархия через `parent_operation_id` (campaign содержит
подоперации).

### 7.5 Слой 5 — references (связи между сущностями)

```
references (
  id, source_aggregate_type, source_aggregate_id,
  target_aggregate_type, target_aggregate_id,
  binding_kind enum('live' | 'pinned_revision' | 'pinned_time' | 'sample'),
  pinned_event_id uuid,        -- если pinned_revision
  pinned_time timestamp,       -- если pinned_time
  metadata jsonb
)
```

Это решает demo mode + time-travel + dangling refs одновременно. Когда профиль
ссылается на продукт:
- `live` — всегда текущий state
- `pinned_revision` — состояние на конкретной версии
- `pinned_time` — состояние на момент T (replay до T)
- `sample` — sample data из манифеста

### 7.6 Слой 6 — snapshots (для производительности)

```
aggregate_snapshots (
  aggregate_type, aggregate_id, at_event_id,
  payload jsonb, schema_version, created_at
)
```

Для длинных историй (1000+ событий) — checkpoint каждые N событий, чтобы
projection не ребилдилась с нуля. Lazy: создаются по запросу или cron'ом.

---

## 8. CQRS в коде: где живёт логика

Event sourcing = **CQRS** (Command Query Responsibility Segregation). Две
стороны:
- **Write side**: команды → валидация → события в event log
- **Read side**: обычные SQL-таблицы (projections), оптимизированные под запросы

### 8.1 Command handlers (write-side бизнес-логика)

Здесь живёт вся бизнес-логика: расчёт цены, валидация, скидки, налоги.

```php
class UpdateProductPriceHandler {
    public function handle(UpdateProductPrice $command): void {
        $product = $this->projection->find($command->productId);

        if ($product->isLocked()) throw new ProductLockedException();
        if ($command->price < $product->minPrice) throw new PriceTooLowException();
        $effectivePrice = $this->discountRules->apply($product, $command->price);

        $this->eventStore->append(new ProductPriceUpdated(
            productId: $command->productId,
            previousPrice: $product->price,
            newPrice: $effectivePrice,
            currency: $command->currency,
            reason: $command->reason,
            actor: $command->actor,
        ));
    }
}
```

Обычный сервис на Laravel: читает projection, валидирует, эмитит событие.

### 8.2 Projectors (write-side, тупая трансформация)

Берут событие, обновляют projection. Без бизнес-логики — только запись.

```php
class ProductProjector {
    public function on(ProductPriceUpdated $event): void {
        DB::table('products')
            ->where('id', $event->productId)
            ->update([
                'price' => $event->newPrice,
                'currency' => $event->currency,
                'updated_at' => $event->recordedAt,
            ]);
    }
}
```

### 8.3 Query handlers (read-side)

```sql
SELECT * FROM products
WHERE tenant_id = ? AND price BETWEEN ? AND ? AND deleted_at IS NULL
ORDER BY name
LIMIT 20
```

Обычный SQL. С индексами, фильтрами, сортировками, пагинацией. Никаких отличий
от текущей разработки. Eloquent работает. Filament работает. Полнотекстовый
поиск — отдельная projection в Meilisearch / Elastic / Postgres tsvector,
обновляется тем же projector'ом.

### 8.4 Sagas / Process managers (cross-aggregate координация)

Когда событие в одной aggregate должно вызвать действие в другой:

```php
class OutOfStockSaga {
    public function on(InventoryAdjusted $event): void {
        if ($event->newInventory == 0) {
            $this->commandBus->dispatch(new DeactivateProductListings($event->productId));
        }
    }
}
```

Редко нужно, но мощно.

---

## 9. Конкретные паттерны на commerce

### 9.1 Цена с расчётом

Логика расчёта в command handler:

```
Command: AddItemToCart(cart_id, product_id, quantity)
  ↓
Handler:
  1. product = read from products projection (price, tax_rate, in_stock)
  2. unit_price = product.price
     discount = discount_rules.apply(cart, product)
     tax = tax_rules.apply(unit_price - discount, jurisdiction)
     line_total = (unit_price - discount + tax) * quantity
  3. Validate: in_stock >= quantity, cart not frozen
  4. Emit: CartItemAdded(cart_id, product_id, quantity, unit_price, discount, tax, line_total)
  ↓
Projector:
  1. Insert/update cart_items row
  2. Recalculate cart_totals (или отдельный saga)
```

В событии `CartItemAdded` сохраняется расчётная цена на момент добавления —
immutable history of pricing decisions. Через год можно ответить «почему ты
получил эту цену в марте».

### 9.2 Inventory transactions — классический use-case

```
Events:
- InventoryReceived(product_id, quantity, source, cost)
- InventoryReserved(product_id, quantity, cart_id)
- InventoryReleased(product_id, quantity, cart_id, reason)
- InventoryShipped(product_id, quantity, order_id)

Projection:
products.inventory = SUM(received) - SUM(reserved) - SUM(shipped) + SUM(released)
```

Никогда не теряются данные о том как inventory дошёл до текущего состояния.
Аудит идеальный, расследование «почему inventory не сходится» — query по
событиям.

---

## 10. Schema drift — как обрабатывать

Самая болезненная часть. Три стратегии:

### 10.1 Upcasters (рекомендуется как основная)

Старые события не переписываются. Когда projector читает старое событие —
пропускает через **upcaster**, трансформирующий к текущей схеме.

```php
// Schema v1: ProductPriceUpdated(product_id, price)
// Schema v2: ProductPriceUpdated(product_id, price, currency)

class ProductPriceUpdatedUpcaster {
    public function upcast(array $payload, int $fromVersion): array {
        if ($fromVersion === 1) {
            $payload['currency'] = 'USD';  // дефолт для legacy
        }
        return $payload;
    }
}
```

- Преимущество: event log immutable, быстрая миграция
- Недостаток: набор upcasters растёт, нужна дисциплина версионирования

### 10.2 Schema migration с replay

Один раз перепроецируешь event log в новую projection-схему:
1. Меняешь projection table (Laravel migration)
2. Truncate projection
3. Replay всех событий через обновлённый projector
4. Готово

Бесплатно в event-sourced мире (replay нативный), требует downtime для большой
системы.

### 10.3 Versioned events (для крупных breaking changes)

Старый event-type остаётся, добавляешь новый:
- `ProductPriceUpdated` (v1, legacy)
- `ProductPriceUpdatedV2` (новая семантика)

Projector обрабатывает оба. Команды эмитят только V2. Через год — выпиливаешь
V1 (если все события апгрейднуты).

---

## 11. Eventual consistency — главный практический подвох

### 11.1 Sync projection (рекомендуется на старте)

```
BEGIN;
INSERT INTO photon_events (...);
UPDATE products SET ...;  -- projector inline
COMMIT;
```

Простой путь. Атомарно, понятно. Минус — projector в hot path.

### 11.2 Async projection (через outbox + worker)

```
BEGIN;
INSERT INTO photon_events (...);  -- outbox запись внутри
COMMIT;
-- Worker подхватывает event, применяет projector
```

Минус — projection отстаёт на десятки/сотни мс. Read-after-write становится
«возможно ещё не видно». UX может пострадать.

Async — оптимизация когда projection становятся тяжёлыми (поиск, агрегации).
Изначально projections лёгкие — UPDATE одной строки, миллисекунды.

---

## 12. Trade-off'ы честно

### 12.1 Что стоит event sourcing

**Плюсы:**
- Data model реально future-proof
- Audit, time-travel, undo, releases, операции, drafts — всё одной примитивой
- Замена на event-sourcing после релиза = переписать всю persistence-логику
- Многие enterprise-кейсы (compliance, debugging, «что было в момент X»)
  решаются автоматом

**Минусы:**
- Каждая фича дороже: write = event + projection update (или async)
- Eventually-consistent projections (если async) — нужен outbox pattern
- Storage растёт линейно с мутациями (mitigation: archive old events, snapshots)
- Query layer сложнее (для time-travel — replay logic)
- Команде дольше учиться (CQRS / event sourcing — серьёзный mental shift)
- Debugging сложнее (state computed, не «есть в БД»)

Это уровень сложности Notion / Linear / Datomic. Они построились на этом и
выиграли. Они также имели команды и финансирование.

### 12.2 Что меняется в рутине разработки

**95% времени** — пишешь те же сервисы, контроллеры, Eloquent-модели.
Projection-таблицы — обычные.

**5% времени** — на write-path:
- Не пишешь `Product::update($data)` напрямую
- Пишешь `$commandBus->dispatch(new UpdateProduct($data))`, который эмитит
  событие, projector обновляет projection
- Есть некоторая церемония

В обмен — всё что выше бесплатно, без отдельных систем для каждой фичи.

---

## 13. Foundational vs layered

Что обязательно сделать с дня 0 (иначе после релиза переделка катастрофическая):

1. **Append-only event log как источник истины.** Если пишешь напрямую в
   `products`, потом event-source'ить будет невозможно — нет истории как
   добрался до текущего состояния.
2. **Tenant_id на каждом событии и каждой проекции.** Multi-tenancy без day-one
   разметки — переписывание всего.
3. **Schema_version на каждом событии.** Без этого миграция блочных схем =
   массовая переинтерпретация старых данных в темноте.
4. **References как первоклассные сущности с binding_kind.** Inline `product_id`
   без binding metadata — после релиза пиннинг к ревизии добавить = миграция
   всей БД.
5. **Effective_at vs recorded_at split.** Если все события с
   `recorded_at = now()`, scheduled publishing невозможен без переписывания
   event-stream'а.
6. **Aggregate boundaries чёткие.** Что `aggregate_type`, что `aggregate_id` —
   реши сразу. Объединять/разъединять aggregate'ы постфактум — переписывание
   истории.

Что можно добавить позже без боли:
- Visual UI для releases — фронт, не данные
- Operations log UI — данные есть в `photon_events.operation_id`, фронт потом
- DAG / branches для releases — `parent_release_id` в схеме, layer сверху
- Time-travel queries — данные есть, query API строится по необходимости
- CRDT (Yjs) для co-editing — отдельный слой поверх событий
- Snapshots для производительности — добавляются когда продакшн заскрипит
- Cherry-pick / merge tooling — на event-логе делается без миграций
- Bitemporality (full valid_time history) — `effective_at` хватит на 95%

---

## 14. Дисциплина: единственное что разрушает event sourcing

**Event sourcing «наполовину» хуже чем обычный CRUD.**

Если 50% мутаций через events, 50% напрямую в projection:
- History неполная
- Audit рваный
- Restore невозможен
- Time-travel показывает фантомные состояния
- Releases ломаются на промежуточных правках
- Operations не реверсивны

Дисциплина: либо все mutations через event store, либо никакие. Это accept'ится
на всю команду один раз и до конца.

«На этот раз сделаю напрямую, время поджимает» — корни будущих многомесячных
рефакторингов.

---

## 15. Что делать с `pkg/php/versioned-state`

Сейчас core-механизм существует и `WebsiteProfileVersionedRepositoryHydrator`
его использует. Это правильная архитектурная ставка — DAG вынесен в reusable
layer.

Логичное расширение:
1. Сделать `versioned-state` универсальным для любой entity которая хочет DAG
   (через один hydrator/repository)
2. Добавить `linear-versioned-state` (или mode внутри versioned-state) для
   линейных историй без branches
3. Добавить `audit-log` пакет — отдельная зависимость, plug-in style для всех
   foundation'ов

Foundations подписываются на нужный tier:
- profile-foundation → versioned-state (DAG, если останется)
- settings-foundation → linear-versioned-state (history)
- любой → audit-log (event log)

В event-sourced варианте всё это **сводится к одному пакету**: `event-store` +
`projector` + `command-bus`. Foundation'ы используют один и тот же низ.

---

## 16. Подвох: сейчас snapshot — whole tree

Profile snapshots в текущей реализации — whole workspace tree. Если в профиле
1 документ, правишь — snapshot всего профиля. Это OK для маленьких профилей
(10-20 блоков), плохо для marketplace'ов (1000+ продуктов в каталоге как часть
профиля).

При переходе на event-sourced foundation проблема исчезает: продукты — отдельный
aggregate, profile ссылается на них через `references` с binding_kind. Whole
tree больше не snapshot'ится.

Если по каким-то причинам остаётся текущая модель — нужен либо sub-tree
snapshots (отдельный DAG на крупные подузлы), либо reference snapshots (snapshot
хранит ID каталог-ревизии, не контент).

---

## 17. Главное предупреждение про DAG на профиле

В текущей реализации DAG используется как линейная история — branches есть в
схеме, но реально не задействованы. Это **техническая роскошь без use-case'а**
сейчас.

Если идём на event-sourced foundation — DAG-нативность для releases получается
бесплатно через `parent_release_id` + `release_dependencies`. Profile-level DAG
становится не нужен.

Если остаёмся на текущей модели — стоит хотя бы пересмотреть granularity:
- Per-document линейные ревизии вместо whole-workspace snapshot'ов
- Profile-level snapshots только при explicit publish action (а не на каждый
  save)
- Workspace = current draft state, profile-revision = published state at point T

---

## 18. Остережение про Filament — нужен адаптер

Filament заточен под прямой Eloquent-CRUD: формы вызывают `$model->save()`,
RelationManager делает `$relation->create()`, inline-edit в таблицах пишет
напрямую. **Это нарушает инвариант event-sourcing'а** (см. секцию 14):
projection становится впереди event log'а, history неполная, audit рваный,
restore невозможен.

Без адаптера Filament — точка где система ломается тихо.

### 18.1 Что должно быть сделано до первого Filament-ресурса в проде

**1. Trait `ReadOnlyProjection` на все Eloquent-модели проекций.**

Принудительный инвариант: любая попытка прямой записи бросает исключение,
кроме контекста projector'а.

```php
trait ReadOnlyProjection {
    public function save(array $options = []): bool {
        if (!app(ProjectorContext::class)->isApplying()) {
            throw new ProjectionWriteForbiddenException(static::class);
        }
        return parent::save($options);
    }

    public function delete(): ?bool {
        if (!app(ProjectorContext::class)->isApplying()) {
            throw new ProjectionWriteForbiddenException(static::class);
        }
        return parent::delete();
    }
}
```

Эффект: любой код в команде/плагине/Filament-resource'е, забывший пройти через
command bus, **падает в dev/staging немедленно**. Прод не выпустит регрессию.

**2. Базовый класс `EventSourcedResource` для Filament.**

Перехватывает write-пути ресурса. Конкретный resource описывает только маппинг
«данные формы → команда»:

```php
abstract class EventSourcedResource extends Resource {
    abstract protected function commandForCreate(array $data, string $newId): Command;
    abstract protected function commandForUpdate(Model $record, array $data): Command;
    abstract protected function commandForDelete(Model $record): Command;
}

trait DispatchesEventSourcedMutations {
    protected function handleRecordCreation(array $data): Model { /* dispatch + fresh */ }
    protected function handleRecordUpdate(Model $record, array $data): Model { /* dispatch + fresh */ }
    protected function handleRecordDeletion(Model $record): void { /* dispatch */ }
}
```

Базовые Pages (`CreateRecord`, `EditRecord`) переопределяют `handleRecord*` —
вызывают command bus, возвращают `$record->fresh()` (sync projection).

**3. Адаптер для Custom Actions и Bulk Actions.**

Любой `Action::make(...)->action(fn ($record) => $record->update(...))` —
запрещён. Должно быть `->action(fn ($record) => app(CommandBus::class)->dispatch(...))`.

Bulk-actions особенно важны — пачка событий должна нести общий `operation_id`
для reversibility.

**4. Адаптер для RelationManager'ов.**

Inline-create/edit в RelationManager'ах перехватывается аналогично через
`handleCreate` / `handleUpdate` с диспатчем команд.

### 18.2 Drafts/Published в UI Filament

Если projection держит `current_payload` + `draft_payload` — ресурсу нужно
понимать какой контекст редактируется.

Подходы:
- **Tabs в форме** — `Forms\Components\Tabs` с переключателем Published/Draft,
  команда выбирается по активному табу. Совпадает с UX Sanity Studio
- **Две модели на одну таблицу** — `Product` и `ProductDraft` через scope'ы,
  два Filament Resource'а
- **Resource с filters** — переключатель «View: published / draft / both»

Tabs — наиболее естественно для Filament, рекомендуется как дефолт.

### 18.3 Optimistic concurrency

Filament не знает про event-store concurrency. Адаптер должен:
- Хранить `expected_event_id` в скрытом поле формы (`Forms\Components\Hidden`)
- Передавать в команду
- Command handler проверяет head — если двинулся, бросает `StaleStateException`
- EditRecord ловит, показывает Notification «конфликт, перезагрузите запись»

Можно стартовать с last-write-wins (без проверки), но **поле в форме заложить
сразу** — добавить проверку потом без миграции UI.

### 18.4 Validation — единый источник правды

Два валидатора (Filament rules + command handler) — путь к расхождению.
Решение: shared validator-объект, оба потребителя дёргают одни правила.

```php
class ProductPriceValidator {
    public function rules(): array { /* ... */ }
}
```

Filament валидирует UX-уровнем (быстрый feedback), command handler — финальная
защита и бизнес-инварианты (не только формат, но «цена не ниже минимальной для
категории»).

### 18.5 Конфликты с экосистемой Filament

Плагины которые пишут напрямую в БД нарушают инвариант. До использования —
аудитировать.

Не нужны (заменяются event-sourcing'ом):
- Activity Log плагины (Spatie ActivityLog) — event log это и есть audit
- Revision/version плагины — events это и есть revisions
- Soft delete — `deleted_at` колонка projection заполняется проектором,
  trait `SoftDeletes` не нужен

Нужны с осторожностью / обёртками:
- MediaLibrary — загрузка медиа = команда, не прямой Eloquent
- Tags / Taxonomy плагины — тоже через команды
- Любой плагин с inline-write на табле/relation — обернуть или отключить

При onboarding'е нового плагина — checklist:
1. Пишет ли он в БД напрямую?
2. Если да — можно ли перехватить через события Filament/Laravel?
3. Если нет — отказаться или форкнуть

### 18.6 Sync projections как обязательное условие на старте

Адаптер возвращает `$record->fresh()` после dispatch — это работает **только
при sync projections**. Если projection async через очередь, `fresh()` вернёт
старое состояние, Filament покажет неконсистентный UI.

→ Async projections включаются **только** для тяжёлых проекций (поиск,
агрегации), и Filament read'ит из основной sync projection.

### 18.7 Налог разработки

Filament Resource на event-sourced проекте — **+30-50% времени** против обычного
CRUD-resource'а. Это плата за audit/history/restore/releases которые
получаются из коробки на data-уровне.

Базовый класс + trait снимают 80% boilerplate'а, остаётся маппинг команд и
обёртка нестандартных мест. После 3-4 ресурсов паттерн становится автоматическим.

### 18.8 Сводка

Filament работает на event-sourced проекте, но **перестаёт быть «магическим
CRUD'ом»** и становится «UI-фабрикой над command bus'ом». Без адаптера — это
бомба замедленного действия.

Минимум что должно быть готово до использования Filament в прод:
1. `ReadOnlyProjection` trait как принудительный инвариант
2. `EventSourcedResource` + `DispatchesEventSourcedMutations` базовый класс
3. Конвенция Custom/Bulk Actions через command bus
4. Решение по drafts/published UX (tabs / две модели / filters)
5. Audit плагинов перед использованием

Без этих пяти пунктов Filament в проекте лучше не запускать — каждый забытый
прямой write обнаружится через месяцы как «история неполная, восстановить нельзя».
