# Photon — конкурентный обзор: что у нас, что у них, что красть

Статус: живой документ. Обновлять при сдвигах в продукте и при появлении новых
конкурентов / фич у существующих.

Конкуренты, против которых сравниваем: **Builder.io**, **Webflow**, **Framer**,
**Plasmic**, **Sanity**, **Storyblok**. WordPress/Gutenberg и Notion упоминаются
точечно как источники UX-паттернов.

---

## Позиционирование

Photon — типизированный **code-first block-builder** с тонким Laravel backend'ом,
модульными foundations (auth/commerce/publication/seo/settings), Tiptap+dnd-kit+Zustand
stack'ом и собственной системой interaction action chains.

Ближе всего к **Plasmic** (code-first визуальный редактор) и **Sanity Studio**
(модульность через плагины), с уникальной фишкой — Laravel backend и собственный
auth/interaction flow.

---

## Что у нас сделано лучше или необычно

### 1. Field-level localization (`localized | shared`)

`demo/pkg/npm/photon-foundation/photon/src/types.ts:35-39`

Локализация размечена **на уровне поля**, не документа. Большинство CMS (Sanity,
Strapi) идут от документа. Storyblok и мы — от поля: «title локализован, slug
shared». Это правильнее для UI-блоков, где цвет/layout/иконка не должны
мультиплицироваться по локалям.

Уровень: Storyblok.

### 2. Action chains с conditional guards (tri-valued logic)

`demo/pkg/npm/photon-foundation/photon/src/helpers/action-policy.ts`

`buildActionPlan` с `MAX_PLAN_DEPTH=10`, cycle detection, and/or/not/eq, **trinary**
(true/false/unknown). Декларативный policy DSL. Builder.io даёт visibility-conditions,
но они бинарные и не цепляются. Webflow interactions — императивные timeline'ы.

Это объективно сильнее аналогов.

### 3. Auth-gated action plan continuation (`pendingActionPlan`)

`demo/pkg/npm/photon-foundation/photon/src/context/photon-store.ts:153-158, 903-1010`

Модель «триггер открыл prerequisite surface (login), после закрытия продолжить план».
Builder/Webflow это решают callback'ом «после login сделай X» — императивно. У нас
смоделировано как FSM. Идея топ; реализация требует рефакторинга
(см. [photon-state-refactor.md](photon-state-refactor.md)).

### 4. Кит-контракт через `package.json` поле

`demo/nextjs/scripts/sync-photon-kits.mjs:59-86`

`photon.installableKitExport` в `package.json`. Чище чем Sanity plugin manifest или
Plasmic codegen — нет magic file lookup, всё в стандартном поле. Webflow «themes»
вообще не модульные. Если идём в marketplace китов — этот контракт ляжет в основу.

### 5. Foundations как отдельные npm-пакеты

auth-foundation, commerce-foundation, publication-foundation, seo, settings-foundation.
Похоже на Sanity plugins, но более изолированно. Удобнее чем Webflow/Framer (монолит)
и сравнимо с Plasmic.

### 6. Boring tech stack

Tiptap + dnd-kit + Zustand. Никакой проприетарной магии. Builder.io — кастомный editor;
Webflow — собственное всё; Framer — собственное всё; Plasmic — кастомное. Контрибьюторам
не нужно учить отдельный фреймворк.

### 7. Богатая палитра inspector field kinds

`demo/pkg/npm/photon-foundation/photon/src/studio/inspector-panel/`

text/textarea/rich-text/number/url/color/select/toggle/tags/json/repeater/image/gallery/
contribution-list. Уровень Sanity. Builder сравним. Webflow меньше типов.

---

## Что хуже или критично отсутствует

### 1. Нет undo/redo — КРИТИЧНО

См. [photon-state-refactor.md:161-162](photon-state-refactor.md). Любой редактор без
undo воспринимается как сломанный. Builder/Webflow/Framer/Sanity/Notion — у всех есть,
причём через **command pattern**, не snapshot diff.

### 2. Нет responsive breakpoint editor — КРИТИЧНО

Сейчас responsive выражается через conditional fields на блоке. У Webflow, Framer,
Builder — отдельный режим: переключаешь viewport (desktop/tablet/mobile), каждое поле
имеет per-breakpoint override. Огромная разница в UX. Без этого теряем
дизайн-ориентированных юзеров.

### 3. Нет revision history с diff

Только `contentRevision` число + idb draft. Sanity показывает дерево ревизий с
восстановлением одной кнопкой. Builder.io — то же. Без этого content-команды боятся
редактировать.

### 4. Нет real-time co-editing

Стандарт: Sanity (Yjs), Figma, Notion, Builder. Photon — single-writer. На команду
из 3+ человек уже больно.

### 5. Нет data bindings + variants

Builder это их killer feature: блок декларирует канал, канал указывает на live API /
sample / external data source / variant. У нас резолвинг данных размазан между props
и runtime queries.

Эта дыра разблокирует одной абстракцией: demo mode, A/B, external sources. См.
отдельный план реализации в Tier 1 ниже.

### 6. Нет A/B и personalization

Builder, Optimizely, VWO — табличные ставки. У нас один комментарий про
«session A/B bucket» в типах, без реализации.

### 7. Тонкий backend

В Laravel две таблицы (`photon_documents`, `photon_site_settings`). Нет audit log,
webhooks, multi-env (preview/staging/prod), multi-tenancy, scheduled publish. Sanity
и Builder имеют content lake с историей и webhooks на change events. На B2B/SaaS
это станет блокером быстро.

### 8. Нет CDN / image optimization

Уроженец 2026-го: загружаешь jpg → получаешь автоматический webp/avif/responsive
srcset. Next/Image даёт частично, но без CDN и transforms на бэке. Builder.io имеет
своё image API; Webflow/Framer хостят и оптимизируют.

### 9. Нет визуального content-type / data-model editor

Sanity Studio и Strapi позволяют создавать новые модели данных в UI. Photon требует
кода в ките. Это сознательный code-first выбор (как Plasmic) — но если будет
non-dev юзер, это станет потолком.

### 10. Нет slash menu / command palette

Notion-style `/ → table`, `/ → image` — стандарт быстрого ввода. У нас insert zone
между блоками — это ОК, но slash menu быстрее. Webflow добавил, Framer тоже.

### 11. Прочее (минор)

- Multi-select & batch operations — single-block-at-a-time
- Block transforms (Gutenberg «paragraph → heading»)
- SEO auto-generation — всё руками
- OAuth/SSO — только email/password
- Role-based access — только authenticated/guest binary

---

## Что красть — приоритизировано

### Tier 1 — критично, в ближайшие 6 месяцев

#### 1.1 Undo/redo через command pattern (Sanity / Notion)

Не snapshot. Каждая мутация через store — это `Command` с `apply` + `inverse`.
Стек команд + redo-стек. Tiptap уже даёт undo для текста — обвернуть в общий стек
документа.

#### 1.2 Responsive breakpoints как у Webflow

Поле может быть `value` (общее) или `valueByBreakpoint: {desktop, tablet, mobile}`.
Inspector показывает текущий viewport, edits идут в активный breakpoint. Каскад:
mobile наследует tablet наследует desktop. Глубокая работа, но без неё дизайнеры
уйдут.

#### 1.3 Data bindings (Builder-style)

Блок декларирует канал данных + `sampleData` в манифесте. Документ профиля для каждого
блока хранит `binding.source: 'live' | 'sample' | 'auto' | external`. Profile-level
`preview_mode` — batch-override поверх всех bindings.

Разблокирует: demo mode (исходный запрос), A/B, external data sources, public preview
шаблонов до регистрации — одной абстракцией.

#### 1.4 Revision history (Sanity)

Laravel: `photon_document_revisions(document_key, revision_id, document jsonb,
created_at, author)`. UI: таймлайн справа в studio с восстановлением. Не сложно,
огромный value.

### Tier 2 — серьёзный value, в течение года

#### 2.1 Slash menu для вставки блоков (Notion)

Внутри Tiptap или поверх canvas insert zone: `/` → fuzzy search всех зарегистрированных
блок-типов → enter вставляет.

#### 2.2 Block patterns / шаблоны секций (WordPress Gutenberg, Webflow)

«Сохранить выделенные блоки как pattern». Юзер потом вставляет pattern в другое место.
Многоразовость на уровне композиций, не отдельных блоков. Простая БД-таблица + UI.

#### 2.3 Targeting / personalization variants (Builder)

Документ имеет `variants[]` с условиями (locale, audience, AB-bucket). Резолвер
выбирает применимый. Совместимо с уже существующим guard-DSL.

#### 2.4 Real-time co-editing через Yjs

Большой кусок работы, но Yjs+Tiptap уже интегрированы (TiptapCollaboration). Document
state — другой кусок (нужен Y.Map для блоков). Делать когда станет нужно командам.

#### 2.5 Visual data-model editor (Sanity Studio Schema UI)

Если хотим не-dev юзеров — admin UI для создания block-типов и content models без
кода. **Архитектурный** выбор: либо мы Plasmic (code-first, dev-only), либо Sanity
(UI + code).

### Tier 3 — приятно, не критично

- **Asset pipeline с трансформациями** — Cloudflare Images / imgproxy / Bunny
- **Webhooks** — Laravel events на change → POST
- **Scheduled publish** — отдельная таблица + cron
- **Multi-cursor presence** — после Yjs почти бесплатно
- **Block transforms** (Gutenberg) — «paragraph → heading»
- **SEO auto-generation** — hero.title → page.title

---

## Стратегический вопрос (не решён)

Сейчас Photon обслуживает четыре аудитории сразу:

| Аудитория | Must-have | Сейчас |
|---|---|---|
| Devs | DX, типизация, контракты | ✓ |
| Бизнес-юзер | undo/redo, breakpoints, history, real-time | ✗ |
| PHP-shop | admin, API | наполовину |
| Kit publisher | marketplace, versioning, sandbox | ✗ |

**Выбор основной аудитории определяет приоритеты** Tier 1:
- Бизнес-юзер → 1.1 + 1.2 + 1.4 обязательны
- Dev-tooling → отложить, делать DX (storybook integration, codegen, type-safe
  block contracts)
- Kit marketplace → версионирование китов и sandbox в первую очередь, остальное потом

Без приоритезации добавляем фичи и получаем «всем понемногу, никому полно».

---

## Связанные документы

- [photon-state-refactor.md](photon-state-refactor.md) — рефакторинг state-machine
  логики (use-studio-persistence, pendingActionPlan); пересекается с Tier 1.1
  (undo/redo) и упоминанием continuation FSM.
