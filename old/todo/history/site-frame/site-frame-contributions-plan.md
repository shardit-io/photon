# Photon Contributions: план перехода на DB-driven extension UI

## 0. Проблема

Сегодня пакеты (`commerce-photon`, `auth-photon`, …) регистрируют capability в site-frame через `createPhotonSiteFrameExtension()`. Это правильный IoC: host знает только контракт, пакет приносит компонент, label, видимость.

Но **per-profile контроля над этими capability у пользователя нет**:
- `isVisible` — функция в коде пакета.
- `label` — берётся из i18n пакета, не из профиля.
- `order` — число в коде пакета.
- В инспекторе нет ни списка зарегистрированных contribution'ов, ни toggle/override/reorder UI.

В результате kit'ы (например `dve-palochki`) дублируют поля (`cartLabel`, `cartHref`, `accountHref`, …) в собственных block-props, чтобы хоть как-то дать пользователю UI-контроль. Эти дубликаты **не подключены к реальному рендеру** — корзину рисует `commercePhotonSiteFrameExtension`, а не header-блок kit'а. Это одновременно нарушает DRY и вводит пользователя в заблуждение.

Цель: **сделать contribution'ы first-class сущностью, у которой есть DB-side override-слой**, а kit-блоки перестают воспроизводить эти поля у себя.

## 1. Принципы (non-negotiable)

1. **Capability — DX-контракт.** Пакет регистрирует contribution declaratively: id, slot, default props, render-компонент, availability-предикат.
2. **Override — per-profile DB-state.** Видимость, label, порядок, любые user-настраиваемые поля — лежат в profile-side store, не в `block.props` структурного блока.
3. **Slot — open registry, не enum.** Любой пакет/kit может объявить новый slot через `definePhotonSlot`. Регистрация contribution'а в незадекларированный slot — ошибка композиции.
4. **Reuse existing cascade resolver.** В проекте уже есть generic cascade scope ladder (`package-default → site → locale → route-family → route-context → page → component → action-flow → workspace-draft → user-session`) и helper'ы `comparePhotonCascadable`/`sortPhotonCascade`/`dedupePhotonCascadeBy` в [override-resolution.ts](demo/pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts). Contribution overrides должны быть `PhotonCascadable`-shape и резолвиться через `dedupePhotonCascadeBy(items, c => c.contributionId)`. Не плодим параллельный механизм. Page/component/locale scope'ы получаем "бесплатно" — они уже first-class в существующей лестнице.
5. **Site-frame owns slot composition.** Структурный блок (header/footer/mobile-bottom-bar) — это контейнер; список contribution'ов в нём решает site-frame, а не сам блок.
6. **DB — единственный runtime источник.** Никаких in-code fallback'ов после создания профиля. Inspector редактирует именно тот объект, который рендерится.
7. **Profile template > package defaults.** Если scenario написал override для contribution'а — он перекрывает defaults пакета при seed профиля.
8. **Forward-compatible overrides.** Поля, которые пакет убрал из `configurable`, остаются в DB как мусор и игнорируются резолвером. Поля, которые пакет добавил, fall-back'аются на `defaults`. Никаких миграций override'ов между версиями пакета.
9. **Drafts через существующий IDB-слой.** Override-правки в инспекторе попадают в IDB-draft, как block.props. Publish переносит в DB.
10. **Graceful degrade при удалении пакета.** Если extension убрали из `modules[]`, его override'ы остаются в DB, но не рендерятся; в инспекторе помечаются как orphan с кнопкой «Forget».
11. **No magic strings в host.** Host никогда не делает `if (id === "commerce.cart")`. Вся специфика — внутри contribution.
12. **Локализация — ru + en по умолчанию.** Любой locale, добавленный в профиль в runtime, поддерживается без правок пакетов: defaults и overrides обращаются с локалями как с произвольными ключами.

## 2. Доменный словарь

| Термин | Значение |
|---|---|
| **Slot** | Именованная точка расширения. Объявляется через `definePhotonSlot(...)`. У slot'а есть `id`, `scope` (например `"site-frame"`, `"page"`, `"block"`), и контракт `context` (форма props, гарантированных компоненту contribution'а). |
| **Contribution** | Capability, зарегистрированная пакетом в slot. Уникальна по `id` (`commerce.cart`). Имеет `defaults`, `configurable` schema, `isAvailable` предикат, render-компонент. |
| **Contribution Override** | Per-profile patch contribution'а: `{ enabled?, order?, label?, ...customFields }`. Хранится в `profile.contributionOverrides[scope][contributionId]`. |
| **Slot Layout** | Per-profile упорядоченный список enabled+available contribution'ов одного slot'а. Вычисляется резолвером. |
| **Resolved Contribution** | Финальный объект для рендера: `{ ...defaults, ...override, component, slotContext }`. |
| **Scope** | Уровень, к которому относится override-запись. Сейчас активный — `"site-frame"`. Зарезервированы под будущее: `"page:<routeId>"`, `"block:<blockInstanceId>"`, `"dashboard"`. Форма строки open-ended. |

## 3. DX: API

### 3.1. Декларация slot'а

Slot объявляется core'ом или пакетом, который владеет точкой расширения.

```ts
// pkg/npm/photon/src/site-frame/slots.ts (core declares core slots)
export const headerActionsSlot = definePhotonSlot({
  id: "header.actions",
  scope: "site-frame",
  description: "Right-aligned action items in the header",
  context: {} as { profile: Profile; currentLocale: string },
});

export const footerColumnsSlot = definePhotonSlot({
  id: "footer.columns",
  scope: "site-frame",
  context: {} as { profile: Profile; currentLocale: string },
});

export const mobileBottomBarItemsSlot = definePhotonSlot({
  id: "mobile-bottom-bar.items",
  scope: "site-frame",
  context: {} as { profile: Profile; currentLocale: string },
});
```

Kit может объявить свой slot:

```ts
// photon-marketplaces-kit/src/.../slots.ts
export const marketplaceBannerStripSlot = definePhotonSlot({
  id: "marketplace.banner-strip",
  scope: "site-frame",
  context: {} as { profile: Profile; currentLocale: string },
});
```

Регистрация contribution'а в незадекларированный slot → ошибка composition'а на старте app.

### 3.2. Регистрация contribution'а — happy path

```ts
// pkg/npm/commerce-foundation/commerce-photon/src/site-frame.ts
import { definePhotonSiteFrameContribution } from "@init/photon";
import { headerActionsSlot } from "@init/photon/slots";
import { CommerceCartAction } from "./components/CommerceCartAction";

export const commerceCartContribution = definePhotonSiteFrameContribution({
  id: "commerce.cart",
  slot: headerActionsSlot,

  defaults: {
    enabled: true,
    order: 20,
    label: { ru: "Корзина", en: "Cart" },
    href: "/cart",
    icon: "shopping-bag",
  },

  // Какие поля пользователь может переопределить в инспекторе.
  // Если поле не в `configurable`, оно не показывается в UI и
  // override игнорируется при resolve.
  configurable: {
    enabled: { kind: "toggle", label: "Show cart" },
    label:   { kind: "localized-text", label: "Label" },
    order:   { kind: "order" },
    // href НЕ конфигурируется — это маршрут пакета, а не контента
  },

  // Runtime-предикат пакета. НЕ user-toggle (это `enabled`), а
  // бизнес-правило: например, b2b-профиль без checkout.
  isAvailable: ({ services, profile }) =>
    services.commerce.isCheckoutEnabled(profile.id),

  component: CommerceCartAction,
});

export const createCommercePhotonAppModule = () =>
  createPhotonAppModule({
    id: "commerce",
    slots: [/* пакет может объявить свои slot'ы здесь */],
    contributions: [commerceCartContribution, /* …другие */],
  });
```

**DX-инварианты:**
- `id` — namespaced, обязательно `<package>.<feature>`. Дубликаты — ошибка композиции.
- `slot` — ссылка на объявленный `definePhotonSlot`-объект (не строка), компилятор проверяет совпадение.
- `defaults` — стартовая точка. Никогда не используются как runtime fall-back: при создании профиля seeder либо берёт их as-is, либо применяет override из scenario.
- `configurable` — schema того, что показать в инспекторе. Field types из общего inspector-field registry (`toggle`, `localized-text`, `url`, `order`, `select`, …); свои не плодим.
- `isAvailable` — runtime-предикат, не записывается в DB.
- `component` — единственный imperative-кусок, отдан пакету. Получает `resolved` props и `slotContext`.

### 3.3. Edge: contribution с пакет-приватными полями

```ts
// auth-photon регает account-action.
// Поле `loginRequired` нужно пакету, но юзер не должен его трогать.
defaults: { enabled: true, order: 10, loginRequired: true, label: {...} },
configurable: {
  enabled: { kind: "toggle" },
  label:   { kind: "localized-text" },
  // loginRequired не в configurable → не в UI, не override'ится
},
```

`loginRequired` останется в `defaults` навсегда; resolved-объект всегда возьмёт его из defaults.

### 3.4. Edge: contribution с per-instance кастомными полями

Marketplace kit добавляет «ссылку поддержки» в header.

```ts
export const marketplaceSupportContribution = definePhotonSiteFrameContribution({
  id: "marketplace.support",
  slot: headerActionsSlot,
  defaults: { enabled: true, order: 50, label: {...}, href: "/help" },
  configurable: {
    enabled: { kind: "toggle" },
    label:   { kind: "localized-text" },
    href:    { kind: "url", label: "Link" },  // ← пользователь меняет href
    order:   { kind: "order" },
  },
  isAvailable: () => true,
  component: MarketplaceSupportLink,
});
```

`href` тут конфигурируем, потому что это контент-ссылка, а не системный route пакета.

### 3.5. Edge: один пакет — много contribution'ов в разных slot'ах

Пакет регает массив, каждый со своим id и slot. Composition order между разными пакетами — глобальный (по `defaults.order`). Внутри одного пакета порядок регистрации не значим.

### 3.6. Edge: один контракт-id, разные slot'ы

`commerce.cart` нужен и в `header.actions`, и в `mobile-bottom-bar.items`. Это **две отдельные contribution-декларации** с разными id (`commerce.cart.header`, `commerce.cart.mobile`). Каждая — свой override-record. Не пытаемся сделать «одна сущность в двух местах» — будет хаос override'ов.

### 3.7. Edge: коллизия id

```ts
// Два пакета регнули "commerce.cart" → ошибка при createPhotonApp({ modules: [...] })
throw new PhotonContributionConflict(
  `duplicate contribution id "commerce.cart" from packages: ["commerce", "legacy-commerce"]`
);
```

Падаем рано, на старте app-композиции.

### 3.8. Edge: contribution убрали из пакета между релизами

В DB остался `profile.contributionOverrides["site-frame"]["commerce.legacy-wishlist"]`, но contribution не зарегистрирован.

- Resolve пропускает (нет component, нет defaults).
- Inspector показывает orphan'ов отдельной секцией «Removed by package update» с CTA «Forget».
- DB-данные не удаляются автоматически — мы не знаем, временно ли пакет отключён.

### 3.9. Composition

```ts
// demo/nextjs/src/photon-app.ts
export const photonApp = createPhotonApp({
  services: { http: api },
  modules: [
    createAuthPhotonAppModule(),
    createCommercePhotonAppModule(),
    createMarketplacesPhotonAppModule(),
    projectDemoPhotonModule,
  ],
});
```

Никаких host-side `if`. Никаких списков contribution'ов в host.

## 4. UI/UX: что видит пользователь в инспекторе

### 4.1. Happy path

Открывает Header в инспекторе:

```
┌─ Header ─────────────────────────────────┐
│ ▸ Brand                                  │
│ ▸ Search                                 │
│ ▾ Actions                                │
│   ┌────────────────────────────────────┐ │
│   │ ☰  ☑ Cart            label: Корзи..│ │  ← clicked, expanded ↓
│   │     ┌─────────────────────────┐    │ │
│   │     │ Label (ru): Корзина  ↺  │    │ │
│   │     │ Label (en): Cart     ↺  │    │ │
│   │     └─────────────────────────┘    │ │
│   │ ☰  ☑ Account         label: Кабине..│ │
│   │ ☰  ☑ Support link    label: Помощь  │ │
│   │      url: /help                    │ │
│   │ ☰  ☐ Wishlist  (off)                │ │
│   └────────────────────────────────────┘ │
│ ▸ Locale switcher                        │
└──────────────────────────────────────────┘
```

- **☰** — drag-handle. Reorder пишет integer-`order` всем затронутым contribution'ам в одном patch'е.
- **☑/☐** — toggle `enabled`.
- **↺** — Reset-to-default рядом с каждым изменённым полем. Удаляет конкретный ключ из override-записи (или всю запись, если она стала пустой).
- Список **derived** из зарегистрированных contribution'ов: пользователь не может добавить «свой» action из инспектора (это DX-уровень).

### 4.2. Reset-to-default

Два уровня:
- На поле — стирает один ключ override'а.
- На contribution — кнопка «Reset all» в expand-области, удаляет всю override-запись, contribution возвращается к defaults пакета.

### 4.3. Edge: новый contribution после создания профиля

Пакет в новой версии добавил `commerce.recent-orders`. Пользователь открывает инспектор:
- Contribution показывается с `defaults`.
- Подсветка «New» на одной сессии.
- Override-записи в DB ещё нет — создастся при первой правке.

### 4.4. Edge: contribution скрыт через `isAvailable`

Корзина выключена для b2b-профиля.
- Строка серая, подпись «Hidden by commerce: checkout disabled».
- Toggle `enabled` всё равно редактируется (пользователь готовит профиль к включению), но в превью контрибуция не рендерится — `isAvailable` всегда финальный гейт.

### 4.5. Edge: orphan'ы

```
│ ▾ Removed by package update              │
│   commerce.legacy-wishlist  [Forget]     │
```

«Forget» — удаляет orphan-запись из DB.

### 4.6. Edge: пустой slot

Все contribution'ы выключены → header рендерится без actions-области (через тот же null-guard, что мы уже применили в Phase 10). Inspector показывает пустой list нормально.

### 4.7. Edge: новый locale в профиле

Профиль имел `ru + en`, добавили `kk`.
- Defaults пакета (`ru`/`en`) — у `kk` ничего нет → resolve fall-back'ается на defaultLocale профиля.
- Override-label — пусто для `kk` → fall-back туда же.
- Inspector сразу показывает поле `Label (kk)` рядом с `ru`/`en` — пакет не нужно править.

### 4.8. Drafts

Все правки идут в IDB-draft (см. "Drafts in IDB" decision). Publish переносит весь pending-state по contribution-overrides атомарно вместе с block.props.

### 4.9. Mobile-bottom-bar

Тот же UI, slot `mobile-bottom-bar.items`. Layout-блок не имеет своего поля `items`; читает resolved slot.

## 5. DB: схема хранения

Используем существующий generic cascade pattern (`PhotonCascadable` из [override-resolution.ts](demo/pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts)). Каждый override — cascadable-запись с явным `scope`, `priority?`, `packageName`. Резолвер обрабатывает их через ту же лестницу, что и action-policies/site-data/etc.

```ts
// контракт нового API (живёт в new contributions/ модуле)
import type { PhotonCascadable } from "../helpers/override-resolution";

export type PhotonContributionOverride = PhotonCascadable & {
  contributionId: string;
  // scope наследуется от PhotonCascadable: "package-default" | "site"
  // | "locale" | "route-family" | "route-context" | "page" | "component"
  // | "action-flow" | "workspace-draft" | "user-session"

  // Поля override'а (must come from contribution.configurable)
  enabled?: boolean;
  order?: number;
  label?: PhotonLocalizedString;
  href?: string;
  // … любые other fields из contribution.configurable
};

// Где живёт в profile:
// PhotonSiteSettings (Record<string, unknown>) gets a typed key:
declare module "@init/photon" {
  interface PhotonSiteSettings {
    contributionOverrides?: PhotonContributionOverride[];
  }
}
```

**Почему массив, а не nested record:** cascadable items уже массив-ориентированные. `dedupePhotonCascadeBy` работает с массивами. Несколько override'ов разного scope для одного contribution-id — нормально (например, `site` и `route-family`); резолвер выбирает winner.

**Где в коде живёт:** в `PhotonSiteSettings.contributionOverrides`. Это site-level сейчас — других scope-store пока нет, но page/route/component-level overrides пишутся в *тот же массив* с другим `scope` (когда придёт время).

**Seeding:**
- Preset/scenario может append'ить cascadable override со `scope: "site"`. Если не пишет — резолвер берёт `package-default` напрямую из `contribution.defaults`.
- DB хранит только diff от defaults (winner cascade).

**Drafts:** workspace-draft override — это override со `scope: "workspace-draft"` и более высоким приоритетом. IDB-слой записывает draft с этим scope; publish меняет scope на `"site"` (и удаляет workspace-draft из cascade).

## 6. Render pipeline

```
┌─ App start ──────────────────────────────┐
│ 1. createPhotonApp({ modules: [...] })   │
│ 2. Сбор slots (declared) и contributions │
│    в SlotRegistry / ContributionRegistry │
│ 3. Валидация:                            │
│    - все contributions ссылаются на      │
│      объявленные slots                   │
│    - id'шники contribution'ов уникальны  │
└──────────────────────────────────────────┘

┌─ Render слота X ─────────────────────────────────┐
│ 1. registry.bySlot(X) → contribution[]            │
│ 2. allOverrides = siteSettings                    │
│      .contributionOverrides ?? []                  │
│ 3. Build cascadable candidates:                   │
│    candidates: PhotonContributionOverride[] = [    │
│      // package-default layer                      │
│      ...contributions.map(c => ({                  │
│        ...c.defaults,                              │
│        contributionId: c.id,                       │
│        scope: "package-default",                   │
│        packageName: c.packageName,                 │
│      })),                                          │
│      // site/draft/etc overrides                   │
│      ...allOverrides.filter(o =>                   │
│        registry.has(o.contributionId) &&           │
│        registry.get(o.contributionId).slot.id===X  │
│      ),                                            │
│    ];                                              │
│ 4. winners = dedupePhotonCascadeBy(                │
│      candidates, x => x.contributionId             │
│    );                                              │
│ 5. Для каждого winner:                             │
│    if (!winner.enabled) skip                       │
│    if (!contrib.isAvailable(ctx)) skip             │
│ 6. sort by winner.order (ASC, stable)              │
│ 7. render <contrib.component {...winner}/>         │
│    с slotContext                                   │
└──────────────────────────────────────────────────┘
```

Host (site-frame) при рендере знает только slot id и resolved props — никогда не смотрит на `contribution.id` для условной логики.

**Reuse of cascade machinery:** sort/dedupe — это `dedupePhotonCascadeBy` из [override-resolution.ts](demo/pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts). Conflict detection — `detectPhotonCascadeConflicts` (для warnings в builder при equal-priority overrides из разных пакетов).

**SSR / cache invalidation:** publish profile → инвалидация SSR-кеша страниц, на которых рендерится site-frame (то есть всех). Site-frame draft-state (scope `"workspace-draft"`) рендерится только в editor preview (CSR).

## 7. Что меняется в коде

### 7.1. Core (`pkg/npm/photon/`)
- Новый API: `definePhotonSlot`, `definePhotonSiteFrameContribution`, `SlotRegistry`, `ContributionRegistry`, `resolveSlot`, `useResolvedSlot(slotId)`, типы.
- Расширить inspector field-registry, если нет нужного типа (`order`, например).
- Standard slots (`header.actions`, `footer.columns`, `mobile-bottom-bar.items`) объявляются здесь.
- Удалить старый `createPhotonSiteFrameExtension` без adapter'а (см. принцип 4 из ответов).

### 7.2. Commerce / Auth (`pkg/npm/*-photon/`)
- Каждый action / link → отдельный contribution с явным id.
- `isVisible` функция → `isAvailable` (тот же паттерн).
- Всё, что зашито было в i18n пакета (label'ы), переезжает в `defaults.label` объектом `{ ru, en }`.

### 7.3. Marketplaces kit (`photon-marketplaces-kit`)
- **Header block:** убрать дубликат-поля `cartLabel`, `cartHref`, `accountLabel`, `accountHref`, `supportLinks`. Header читает `useResolvedSlot(headerActionsSlot)` и рендерит resolved-список. Остаются структурные/брендовые поля: `brandLabel`, `tagline`, `logoUrl`, `searchPlaceholder`, `localeSwitcher`.
- **Footer block:** убрать `legalLinks` repeater (покрывается contribution'ом `marketplace.legal-link`).
- **Mobile-bottom-bar block:** убрать `items` repeater целиком. Блок — контейнер для slot'а.
- **Marketplace-specific contribution'ы:** регнуть `marketplace.support`, при необходимости `marketplace.locale-switcher` через `createMarketplacesPhotonAppModule`.
- **Scenario `default.ts`:** убрать `cartLabel`/`accountHref`/etc. Если scenario хочет переопределить какой-то contribution (например, label), пишет минимальный override в `contributionOverrides["site-frame"]`.

### 7.4. Inspector UI
- Новый field-renderer «contribution-list» — показывает зарегистрированные contribution'ы для slot'а с toggle/reorder/expand-on-edit/reset.
- Header/Footer/Mobile-bar block-definition'ы получают одно поле этого типа в schema.

## 8. Self-review против архитектурных правил

| Правило | Соблюдено? | Комментарий |
|---|---|---|
| Core не знает про concrete extensions | ✅ | Host оперирует только slot-id и resolved-props. |
| Extension self-register'ит свои UI/route/component | ✅ | `definePhotonSiteFrameContribution` — единый entry. |
| Top-level composition декларативный | ✅ | `modules: [...]` без условных веток. |
| Один module-entry на extension | ✅ | `createXxxPhotonAppModule()` агрегирует contribution'ы пакета. |
| DRY — нет дубликатов capability в kit'е | ✅ | Marketplaces kit перестаёт хранить cartLabel/accountHref. |
| DB — single source of truth | ✅ | Defaults — стартовая точка; runtime читает merged result. |
| Не тянем legacy adapter | ✅ | `createPhotonSiteFrameExtension` удаляется одновременно с миграцией commerce/auth. |
| Profile template > package defaults | ✅ | Scenario пишет override; resolve-merge гарантирует приоритет. |
| KISS | ⚠ | Появляется новый слой (slot/contribution registry + override store). Это плата за устранение дуализма; альтернатива — оставить дублирование, что хуже. |
| Тестируемость | ✅ | Unit `resolveSlot`; contract «kit не имеет дубликат-полей»; integration «toggle в инспекторе скрывает иконку». |

## 9. Тесты

### 9.1. Unit (`@init/photon`)
- `resolveSlot` корректно мерджит defaults + override.
- `enabled: false` исключает из layout.
- `isAvailable: false` исключает.
- sort стабилен при равных `order`.
- localized-text fallback по locale (override → defaults → defaultLocale).
- override с полем, которого нет в `configurable`, игнорируется (forward-compat).
- override для contribution-id, которого больше нет в registry, не ломает резолв (orphan).

### 9.2. Contract
- В kit'ах нет inspector-полей с именами `cartLabel`, `cartHref`, `accountLabel`, `accountHref` (lint-rule-style контракт).
- Все contribution id уникальны в собранном app.
- Каждый contribution ссылается на declared slot.
- Каждый slot имеет хотя бы одного потенциального consumer'а (block, который его рендерит).

### 9.3. Integration / e2e (demo)
- Создать профиль из `marketplaces-dve-palochki` preset → header показывает Cart, Account, Support в правильном порядке.
- В инспекторе toggle Cart off → перерендер без cart-кнопки, publish → reload → всё ещё без.
- В инспекторе override label «Cart» → «Bag» → перерендер с новым label.
- Reset-to-default возвращает defaults.
- Удалить commerce-модуль из app → Cart-orphan в инспекторе, не в render.
- Добавить новый locale в профиль → label-поля для нового locale появляются в инспекторе автоматически.

## 10. Решённые вопросы (фиксируем как принципы)

| # | Вопрос | Решение |
|---|---|---|
| 1 | Scope override-store | Generic с самого начала (`profile.contributionOverrides[scope][id]`). Live scope сейчас один — `"site-frame"`. |
| 2 | Slot-список — enum или registry? | Open registry. Ядро объявляет свои стандартные, kit может объявить свои. |
| 3 | i18n-источник для default label | Хардкод `{ ru, en }` в `defaults.label` пакета. Контент на уровне профиля — в scenario через override. Новые locale — добавляются runtime в профиль, fall-back в резолвере. |
| 4 | Совместимость со старым API | Не тянем. `createPhotonSiteFrameExtension` удаляется одной волной с миграцией commerce/auth. |
| 5 | Scenario seed для contribution | Profile template > package defaults: scenario пишет минимальный override. |
| 6 | Slot declaration | Через `definePhotonSlot`; регистрация contribution'а в незадекларированный slot — composition error. |
| 7 | Drafts | Override-правки идут через тот же IDB-draft-слой, что и block.props. Publish — атомарно. |
| 8 | Reset-to-default | Per-field (стирает ключ override'а) и per-contribution (стирает запись целиком). |
| 9 | Forward-compat | Лишние поля в override ignored; недостающие поля fall-back на defaults. Миграций override'ов не делаем. |
| 10 | Order semantics | Integer; reorder в инспекторе пишет новые order-значения всем затронутым contribution'ам в одном patch'е. |
| 11 | SSR cache | Publish инвалидирует SSR-кеш страниц с site-frame (то есть всех). Draft-state в IDB рендерится только в editor preview (CSR). |
| 12 | Один contribution в нескольких slot'ах | Не делаем «одна сущность в двух местах». Регистрируем как два contribution'а с разными id (`commerce.cart.header`, `commerce.cart.mobile`). |

## 11. Phasing

| Phase | Scope | Verifiable as done |
|---|---|---|
| **A. Core API** | `definePhotonSlot`, `definePhotonSiteFrameContribution`, registries, `resolveSlot`, `useResolvedSlot`, override-store generic shape, удаление старого `createPhotonSiteFrameExtension`. | Unit-тесты резолвера и валидации зелёные. |
| **B. Migrate commerce / auth** | `*-photon` пакеты переключаются на новый API. Все label'ы переезжают в defaults как `{ ru, en }`. | Demo-app собирается, корзина и account рендерятся через resolved slot. |
| **C. Inspector contribution-list field** | Новый field-renderer с toggle/reorder/expand/reset. Drafts-flow интегрирован. | В demo инспекторе видна редактируемая Actions-секция; правки идут в IDB-draft, publish — в DB. |
| **D. Migrate marketplaces kit** | Удалить дубликат-поля из header/footer/mobile-bar; зарегистрировать marketplace-specific contribution'ы; обновить scenario `default.ts`. | Kit-contract-тест зелёный, dve-palochki preset рендерится без регрессий. |
| **E. SSR invalidation + tests + docs** | Publish-hook инвалидирует SSR-кеш; e2e-тесты; AI_INDEX, GLOSSARY, THATS_THE_WAY entries; README пакетов. | §9 целиком исполнен. |

A → B → C → D — последовательны (D невозможен без A). Внутри каждого phase можно параллелить по пакетам/блокам.

## 12. Non-goals (фиксируем явно)

- **Per-page override** (на главной без корзины, в каталоге с корзиной). Форма данных уже поддерживает scope `"page:<routeId>"`, но resolver/UI для page-scope в этом плане не делаем.
- **Per-block-instance override** (два разных header'а на разных страницах с разной composition). То же самое — форма данных готова, реализация позже.
- **A/B-тестирование contribution'ов** через override.
- **Reorder между slot'ами** (cart из header в footer). Слот фиксирован contribution'ом.
- **Контент в i18n-ключах пакета.** Контент — в profile template / DB.
- **Версионирование contribution'ов** (миграции override'ов между breaking-change релизами пакета). Полагаемся на forward-compat-принцип; миграции делаем ad-hoc если столкнёмся.
- **Drag-and-drop добавления «своего» contribution'а** из инспектора (своего, не зарегистрированного пакетом). Создание contribution'а — DX-уровень.
- **Telemetry / analytics для contribution render'ов.**
