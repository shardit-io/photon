# Interface Locale & Content Locale: Happy Path & Edge Cases

> **V1 Implementation Plan (binding)** — derived from `LOCALE_V1_QUESTIONS.md` answers. Each scenario below is annotated with `**Plan:**` blocks that override defaults from the original spec. Status legend at the bottom of every iteration in `LOCALE_V1_STATUS.md`.
>
> **Out of V1 scope** (deferred):
> - Quick manage languages modal outside Settings (UX 4)
> - Preview per locale (UX 8) — V1.5
> - Version history per locale (UX 14) — used branches instead, fully out
> - Locale comparison view side-by-side (UX 10) — V1.5
>
> **Hard invariants (V1):**
> - Default locale must always be `active`. Status of default locale cannot be changed to `draft`/`inactive`.
> - `og:image` must NOT vary per locale.
> - Translatability is configured per-instance (block instance + profile template), not per-component-type. Default: text → translatable, image → not translatable.
> - Public bundle ships only the user's active locale messages, never others.
> - Translation completeness, missing-translation indicators, and translatability tooling are admin-only — public bundle never imports them.
> - Locale persistence: cookie only (let next-intl handle if it does), no localStorage.
> - SEO per locale flows through the existing `@init/seo` template chain (global → resource → instance), never a flat JSON dump.

## Определения

**Content Locale** — язык контента на сайте
- Хранится в `site.settings.locales`
- Пример: `en`, `ru`, `de`, `fr`
- Определяет какие URL доступны: `/en/page`, `/ru/page`, `/de/page`
- Имеет статус: `active` (публично видна) | `draft` (только для редакторов) | `inactive` (не используется)
- Имеет флаг `isDefault` (fallback при отсутствии locale в URL)

**Interface Locale** — язык UI приложения/админки
- Выбор пользователя/администратора насчет языка интерфейса
- Пример: админ на сайте EN/RU может выбрать "редактировать на RU" или "редактировать на EN"
- Влияет на язык кнопок, меню, сообщений, но НЕ на язык контента
- Может быть сохранена в профиле юзера или в session

---

## Happy Path сценарии (основные)

### ✅ Scenario 1: Monolingual сайт
```
Content Locales: [en (active, default)]
Interface Locale: en
Route: /page
Behavior:
  - Пользователь видит /page на EN
  - Админ видит интерфейс на EN, редактирует EN контент
  - URL не имеет locale prefix
```

### ✅ Scenario 2: Bilingual сайт, админ в режиме основного языка
```
Content Locales: [en (active, default), ru (active)]
Interface Locale: en
User at /ru/page
Behavior:
  - Публичный пользователь видит РУ контент
  - Админ видит интерфейс на EN
  - Админ может переключаться между /en/page и /ru/page для редактирования
  - Переводы UI (кнопки, меню) на EN
```

### ✅ Scenario 3: Админ меняет язык интерфейса
```
Content Locales: [en (active), ru (active), de (active)]
Interface Locale: en → switch to → ru
Behavior:
  - Все кнопки, меню, сообщения переходят на RU
  - Content locale НЕ меняется (все еще редактируем текущий язык)
  - URL остается тем же: /en/page всё еще /en/page
```

### ✅ Scenario 4: Добавление нового языка контента
```
Было:
  Content Locales: [en (active, default), ru (active)]
  
Админ добавляет:
  Content Locales: [en (active, default), ru (active), de (draft)]

Behavior:
  - /de/page возвращает 404 или redirect на EN (draft)
  - Админ может редактировать DE контент (draft mode)
  - DE контент НЕ видна публике
  - После публикации DE → active: /de/page доступна
```

### ✅ Scenario 5: Marking locale as draft
```
Было:
  Content Locales: [en (active, default), ru (active), de (active)]
  
После:
  Content Locales: [en (active, default), ru (active), de (draft)]

Behavior:
  - /de/page возвращает 404 для публичных юзеров
  - Админ с доступом может видеть /de/page в draft режиме
  - Публичная locale switcher не показывает DE
  - publicLocales список НЕ включает DE
  - editableLocales включает DE (для работы над черновиком)
```

### ✅ Scenario 6: Удаление языка контента
```
Было:
  Content Locales: [en (active, default), ru (active), de (draft)]
  
После:
  Content Locales: [en (active, default), ru (active)]

Behavior:
  - DE данные удалены из БД (или marked as deleted)
  - /de/page возвращает 404
  - routing.locales больше не включает de
  - Публичный сайт работает только с EN/RU
  - Админ не может редактировать DE
```

**Plan (V1):** Soft delete is mandatory (Decision 5 → Option C). Deleting default locale must be blocked by validation (see Edge 14). Locale data preserved as `inactive`; restorable from Settings.

### ✅ Scenario 7: Смена default locale
```
Было:
  Content Locales: [en (active, default), ru (active)]
  
После:
  Content Locales: [en (active), ru (active, default)]

Behavior:
  - /page (без prefix) теперь показывает RU вместо EN
  - /en/page всё еще работает
  - hreflang alternate links должны обновиться
  - Existing URLs могут измениться
```

**Plan (V1):** When promoting a non-default locale to default, validation must force its status to `active` first (default-must-be-active invariant). Demoting old default → keeps `active` status, loses `isDefault`. Atomic: validation runs in `normalizePhotonLocaleItems`, not per-form.

### ✅ Scenario 8: Fallback на default locale
```
Content Locales: [en (active, default), ru (active)]
User: /de/page (DE не существует)

Behavior:
  Option A: 404
  Option B: Redirect на /en/page (default)
  Option C: Render с EN контентом на /de/page
  
Decision: нужно выбрать одно
```

**Plan (V1):** Option A (404) for unknown route locale codes. Field-level fallback (within an existing locale page) goes through user-configurable `fallbackLocale` setting (defaults to default locale; admin can disable fallback entirely). See Plan under Section 5.3.

### ✅ Scenario 9: Interface locale не в content locales
```
Content Locales: [en (active, default), ru (active)]
Interface Locale: de (админ выбрал DE язык UI)

Behavior:
  - Интерфейс показывается на DE (если переводы есть)
  - Админ может редактировать EN и RU контент через DE интерфейс
  - Переводы UI компонентов должны быть на DE
  - Это нормально и валидно
```

### ✅ Scenario 10: Multilingual админ редактирует разные locales
```
Content Locales: [en, ru, de, fr, es] (все active)
Interface Locale: ru

Behavior:
  - Админ видит интерфейс на RU
  - Может переключаться между /en/page → /ru/page → /de/page для редактирования
  - Переводы UI - только на RU (можно расширить)
  - Контент разных языков остается независимым
```

---

## Edge Cases & Decisions

### ⚠️ Edge 1: Empty content locales list
```
Content Locales: []

Questions:
  - Это допустимо?
  - Что показывать на публичном сайте?
  - Может ли админ редактировать что-то?
  
Decision:
  ❌ НЕ допускаем empty list
  - При создании сайта ОБЯЗАТЕЛЬНО должна быть минимум одна locale
  - При удалении последней locale - ошибка, нужно оставить хотя бы default
```

### ⚠️ Edge 2: Все locales в draft статусе
```
Content Locales: [en (draft), ru (draft)]
publicLocales: [] (пусто!)

Questions:
  - Публичный сайт полностью offline?
  - Может ли админ редактировать?
  
Decision:
  - publicLocales будет пусто - /en/page и /ru/page возвращают 404
  - editableLocales = [en, ru] - админ может работать
  - Сайт недоступен для публики до публикации
  - Это может быть валидный сценарий (работа над контентом перед launch)
```

### ⚠️ Edge 3: Interface locale не существует в поддерживаемых
```
Content Locales: [en, ru]
Interface Locale: de (админ как-то выбрал)

Но: INTERFACE_LOCALES в app только [en, ru]

Questions:
  - Как админ выбрал DE если его нет?
  - Что делать?
  
Decision:
  - Fallback на первую доступную: en
  - Или fallback на default interface locale из app config
  - Interface locale должна валидироваться против INTERFACE_LOCALES
```

### ⚠️ Edge 4: Module требует locale которого нет на сайте
```
Commerce Module: "я могу работать с [en, ru, de]"
Site Content Locales: [en, ru]

Questions:
  - Ошибка при инициализации?
  - Просто игнорируем?
  
Decision:
  - Модули НЕ объявляют требования к locales
  - Модули работают с тем что есть на сайте
  - При добавлении нового языка - модули автоматически адаптируются
```

### ⚠️ Edge 5: Locale code validation и normalization
```
User navigates to:
  /EN/page (uppercase)
  /en_US/page (underscore variant)
  /en-US/page (kebab variant)
  /xyz/page (невалидный код)

Questions:
  - Как нормализовать?
  - Case-sensitive or case-insensitive?
  
Decision:
  - Норм: lowercase: en, ru, de
  - Не поддерживаем: EN, En, en_US, en-US, xyz
  - Fallback при неправильном коде: 404 или redirect на default
  - Routing должен быть строгий: только válидные codes
```

### ⚠️ Edge 6: Regional locale variants
```
Should we support:
  en, en-US, en-GB (English variants)
  zh, zh-Hans, zh-Hant (Chinese simplified/traditional)
  ar, ar-SA, ar-AE (Arabic dialects)

Questions:
  - Какой format коде: en или en-US?
  - Как обработать в URL'ах?
  
Decision:
  - Пока supports simple codes: en, ru, de
  - Если нужны variants - используем: en_us, en_gb
  - В БД: normalized code (lowercase, underscore for variants)
  - В URL: ту же нормализацию
```

### ⚠️ Edge 7: Interface locale switch меняет URL или нет
```
User at: /ru/page
Interface Locale: ru
User switches interface to: en

Questions:
  - Should URL change to /en/page?
  - Or stay /ru/page but UI on EN?
  
Decision:
  - URL НЕ меняется: остается /ru/page
  - Interface locale = язык UI, НЕ язык контента
  - /ru/page - это content locale
  - Interface preference сохраняется в профиле/session, не в URL
```

### ⚠️ Edge 8: Смена default locale для существующего сайта
```
Было: en (default), ru
Сменили: ru (default), en

Existing URLs:
  /page → был /en/page fallback?
  /ru/page → остается /ru/page?

Questions:
  - Меняем ли старые URLs?
  - Нужны ли redirects?
  
Decision:
  - Default locale НЕ влияет на URL если locale явно указана
  - /en/page = /en/page (всегда)
  - /page (без prefix) → зависит от implementation
    Option A: /page показывает RU контент (новый default)
    Option B: /page редирект на /ru/page (явный)
  - Выбираем Option A: /page без prefix использует default locale
```

### ⚠️ Edge 9: Concurrent edits разных locales
```
Editor 1: редактирует /en/page
Editor 2: одновременно редактирует /ru/page

Questions:
  - Есть ли race conditions?
  - Нужна ли локировка?
  
Decision:
  - Разные locales = разные БД records
  - Не должно быть conflicts
  - Можно редактировать одновременно
  - Если изменяем структуру сайта (блоки) - может быть conflict
  - Нужно обеспечить optimistic updates или locking на уровне сайта
```

### ⚠️ Edge 10: Publishing одного locale не должен меня влиять другие
```
Опубликовали: /de/page (статус draft → active)
Должно ли это повлиять на: /en/page?

Decision:
  - НЕТ, каждый locale независим
  - Публикация DE только меняет статус DE версии
  - /en/page остается как было
  - Это должно быть гарантировано на БД уровне
```

### ⚠️ Edge 11: Translation completeness tracking
```
Content Locales: [en (100%), ru (50%), de (10%)]

Questions:
  - Админ должен видеть % переводов?
  - Как это трекировать?
  
Decision:
  - Возможно потом, но не в scope текущей архитектуры
  - Photon отслеживает какие блоки/поля отредактированы
  - Потом можно добавить analytics: % заполненных полей по локали
  - Пока: просто показываем editableLocales, админ видит что доступно
```

### ⚠️ Edge 12: RTL языки (Arabic, Hebrew)
```
Content Locales: [en (LTR), ar (RTL), he (RTL)]
Interface Locale: ar (RTL)

Questions:
  - Should UI switch to RTL?
  - Is this Photon's responsibility?
  
Decision:
  - Photon передает текущую interface locale
  - App/UI framework handles RTL switching
  - Не наша problem, но важно сохранять это в i18n context
  - locale код может иметь метаданные (direction: ltr|rtl)
```

### ⚠️ Edge 13: SEO & hreflang tags
```
Site with: en, ru, de
Google crawls: /en/page, /ru/page, /de/page

Questions:
  - Кто отвечает за hreflang tags?
  - Photon или приложение?
  
Decision:
  - Photon НЕ отвечает за SEO tags
  - Но должен предоставить все необходимые данные
  - publicLocales, locale коды, isDefault - этого достаточно
  - App может генерировать hreflang самостоятельно
```

### ⚠️ Edge 14: Deleting default locale
```
Content Locales: [en (active, default), ru (active)]
Try to delete: en (default)

Decision:
  - ❌ НЕ позволяем удалить default locale
  - Ошибка: "Cannot delete default locale"
  - Нужно сначала сменить default на другой язык
  - Потом можно удалить старый default
```

**Plan (V1):** Validation enforced by `normalizePhotonLocaleItems` at the Photon-locale boundary. UI in Settings hides the delete button for the default locale and shows a tooltip explaining the constraint. Combined with default-must-be-active invariant — together they guarantee at any point in time at least one `active` locale exists.

### ⚠️ Edge 15: Performance с 50+ languages
```
Content Locales: [en, ru, de, fr, es, it, pt, ja, zh, ko, ar, he, ... 50 всего]
Interface Locales: [en, ru, de, fr, es]

Questions:
  - Как это влияет на performance?
  - Locale switcher UI?
  - Routing?
  
Decision:
  - Routing: next-intl должен справляться
  - UI: можно группировать по регионам (показать dropdown)
  - Storage: site.settings.locales - просто JSON array, OK
  - Messages: отдельный файл для каждого interface locale, OK
  - Потом: может быть lazy-load messages если много
```

---

## Happy Path сценарии (расширенные)

### ✅ Scenario 11: Создание сайта с нескольких языками с самого начала
```
Template: Multi-language preset
Выбор при создании: en, ru, de (все active)
Default: en

Behavior:
  - Сразу все 3 языка доступны
  - Админ может начать редактировать любой язык
  - Публичный сайт показывает все 3 версии
  - /page → fallback на EN
  - /en/page, /ru/page, /de/page все работают
```

### ✅ Scenario 12: Копирование контента из одной локали в другую
```
Сценарий: Админ скопировал EN версию в RU
Content перед:
  RU: пусто или старое содержимое

Content после:
  RU: копия EN структуры и текста
  
Behavior:
  - Структура блоков копируется
  - Текст копируется (но помечена как "needs translation")
  - Админ потом редактирует RU версию
  - EN и RU остаются независимы после копирования
```

### ✅ Scenario 13: Bulk publish всех локалей одновременно
```
Content Locales до:
  - en (draft)
  - ru (draft)
  - de (draft)

Админ действие: "Publish all locales"

Content Locales после:
  - en (active)
  - ru (active)
  - de (active)

Behavior:
  - Все локали переходят в статус active одновременно
  - /en/page, /ru/page, /de/page все доступны публике
  - Одна атомарная операция, не три отдельные
```

### ✅ Scenario 14: Постепенный rollout нового языка
```
День 1:
  Content Locales: [en (active), ru (active)]
  
День 2:
  Content Locales: [en (active), ru (active), de (draft)]
  - Админ начинает переводить на DE
  - Публика НЕ видит DE версию
  
День 7:
  Content Locales: [en (active), ru (active), de (draft)]
  - DE еще не готов, но 90% переведено
  
День 14:
  Content Locales: [en (active), ru (active), de (active)]
  - DE готов и опубликован
  - /de/page становится доступна публике

Behavior:
  - Длительный процесс без влияния на публичный сайт
  - Админ может видеть draft контент
  - Публика не видит незавершенную работу
```

### ✅ Scenario 15: Translation workflow (draft → review → publish)
```
Состояния для RU locale:
  1. draft - админ редактирует
  2. under_review - отправлено на проверку
  3. approved - рецензент одобрил
  4. active - опубликовано и видно публике

Могут быть разные permissions:
  - Editor: может редактировать draft
  - Reviewer: может approve draft
  - Publisher: может publish approved

Workflow:
  Editor (ru) → saves draft → Reviewer (ru) → approves → Publisher → publishes → active
```

### ✅ Scenario 16: Версионирование контента по локалям
```
RU version history:
  - 2024-01-15 10:00 - Published v1.2 (by Admin1)
  - 2024-01-14 15:30 - Published v1.1 (by Admin1)
  - 2024-01-10 09:00 - Published v1.0 (by Admin2)

EN version history:
  - 2024-01-20 14:00 - Published v2.1 (by Admin3)
  - 2024-01-18 11:00 - Published v2.0 (by Admin3)

Behavior:
  - Каждая локаль имеет свою историю версий
  - Они не синхронизированы
  - Админ может откатить RU на v1.0 без влияния на EN
```

### ✅ Scenario 17: Scheduling publication by locale
```
Content статус:
  - en: draft (publish at 2024-02-01 10:00 UTC)
  - ru: draft (publish at 2024-02-01 18:00 UTC)
  - de: active (already published)

Behavior:
  - EN публикуется в 10:00
  - RU публикуется в 18:00 (тот же день, другое время)
  - DE остается active
  - Каждая локаль независимо может быть scheduled
```

### ✅ Scenario 18: Контент меняется по локалям (locale-specific blocks)
```
Сайт: блоки разные для разных локалей

/en/page:
  - Hero block (EN версия)
  - Product list (EN версия)

/ru/page:
  - Hero block (RU версия - может быть полностью другой)
  - Product list (RU версия)

/de/page:
  - Hero block (DE версия)
  - Product list (DE версия)

Behavior:
  - Не просто перевод UI текстов
  - Полностью разная структура допустима
  - Админ EN может редактировать EN блоки
  - Админ RU может создать полностью новые блоки для RU
  - Они не влияют друг на друга
```

### ✅ Scenario 19: Preview нескольких локалей перед публикацией
```
Админ хочет увидеть как выглядит сайт на разных локалях перед публикацией

UI:
  - Locale switcher в preview режиме
  - /preview?locale=en
  - /preview?locale=ru
  - /preview?locale=de
  
Behavior:
  - Админ видит draft версии
  - Может переключаться между локалями
  - Видит какие локали ready to publish, какие не готовы
```

### ✅ Scenario 20: Удаление и восстановление локали
```
День 1: Content Locales: [en (active), ru (active), de (active)]
День 2: Админ удалил DE по ошибке
День 2 (10 минут спустя): Админ восстановил DE из trash/backup

Behavior:
  - DE контент восстановлен
  - История версий intact
  - DE статус как был (active или draft)
  - Публичный сайт не был затронут (recovery был быстро)
```

### ✅ Scenario 21: A/B testing разных языков
```
Сценарий: Тестируем две версии EN контента

Вариант 1:
  /en/page (Control - исходная версия)
  Version: v1.0

Вариант 2:
  /en/page-variant-b (Experiment - новая версия)
  Это может быть:
  - Другой draft locale (ен_var_b)
  - Или отдельная copy с другим slug

Behavior:
  - Можно A/B тестировать разные языки
  - Метрики: язык A vs язык B
  - Потом winner становится new default
```

### ✅ Scenario 22: Миграция сайта с одного языка на другой
```
Было: Только RU контент
Сейчас: Хотим EN как primary, RU как secondary

Процесс:
  1. Создан EN (copy от RU)
  2. EN отредактирован (лучше, чем RU)
  3. Сменили default на EN
  4. Старые RU URLs редиректят на EN с notice "язык выбран"

Behavior:
  - /page (было RU) → теперь EN
  - /ru/page все еще работает (redirect?)
  - Legacy URLs нужно обновить
```

### ✅ Scenario 23: Поиск по разным локалям
```
Сценарий: Пользователь на /ru/page, ищет "продукт"

Questions:
  - Поиск только по RU контенту?
  - Или по всем локалям?
  
Behavior - Option A (Scoped):
  - Поиск по текущей локали
  - /ru/search?q=продукт → результаты только на RU

Behavior - Option B (Global):
  - Поиск по всем локалям
  - /ru/search?q=продукт → результаты на RU + EN + DE
  - С индикатором языка для каждого результата

Выбор: зависит от UX требований
```

### ✅ Scenario 24: Locale-specific performance optimization
```
Сценарий: Разные локали нужны разные ресурсы

/en/page:
  - English fonts (Latin)
  - Optimized для desktop Europe/US

/ar/page:
  - Arabic fonts (RTL)
  - Optimized для mobile Middle East
  - Разные изображения (RTL layout)

/ja/page:
  - Japanese fonts
  - Optimized для East Asia

Behavior:
  - CSS/fonts/images lazy-loaded per locale
  - Не загружаются все шрифты сразу
  - RTL CSS только для RTL локалей
```

### ✅ Scenario 25: Accept-Language header detection
```
User заходит впервые на сайт
Accept-Language: ru-RU, ru;q=0.9, en-US;q=0.8

Site Content Locales: [en (active), ru (active), de (active)]

Behavior:
  - Сайт видит что юзер предпочитает RU
  - /page редирект на /ru/page
  - Или сразу показывает /ru/page
  - Юзер может переключиться на другой язык

Альтернатива без редиректа:
  - /page показывает EN (default)
  - Но в UI есть notice "Suggested: RU" или автоматический switcher
```

### ✅ Scenario 26: Locale preference persistence
```
User заходит: на /ru/page
Переключился на: /de/page
Потом закрыл браузер

Next session: юзер заходит снова
Поведение - Option A:
  - /page → /ru/page (first visited)
  
Поведение - Option B:
  - /page → /de/page (last visited)

Поведение - Option C:
  - /page → default locale
  - Но localStorage/cookie хранит preference: последняя = /de/page

Выбор: хранить в localStorage/cookie, не в URL
```

### ✅ Scenario 27: Mobile UX для locale switching
```
Desktop: Locale switcher в header, dropdown с 10+ языков

Mobile: Тесное место

Решения:
  - Sheet/modal с поиском
  - Иерархический: Regions → Languages
  - Icons + country flags
  - Search field "Find language"
  
Behavior:
  - На мобиле переключение должно быть удобным
  - Не должны занимать весь экран
  - Должна быть опция "search" если много языков
```

### ✅ Scenario 28: Dynamic locale addition from admin panel
```
Admin в админке кликает: "Add Language"
Выбирает: German (de)
Нажимает: "Add"

Процесс:
  1. Валидация: de не в списке
  2. Создание: новый locale entry в БД
  3. Фронтенд: обновляет i18n context
  4. Routing: добавляет de в routing.locales (или re-validates)
  5. UI: locale switcher обновляется в реальном времени

Behavior:
  - Без перезагрузки должно появиться в UI
  - /de/page становится доступна
  - Админ может начать редактировать DE
```

### ✅ Scenario 29: Incomplete content warnings
```
Content Locales: [en (100%), ru (50%), de (5%)]

На странице RU:
  - Block 1: ✅ переведен
  - Block 2: ⚠️ не переведен (пусто или inherit от EN)
  - Block 3: ❌ not started

На странице DE:
  - Block 1: ❌ not started

Behavior:
  - Админ видит какие блоки не переведены
  - Может видеть % completeness per locale
  - Красный icon для not started
  - Жёлтый для partially done
  - Зелёный для completed
```

### ✅ Scenario 30: Fallback content display
```
Content Locales: [en (active), ru (active), de (draft)]
User requests: /de/page (но DE в draft)

Options:
  Option A: 404 - DE не готов, show "page not found"
  Option B: Fallback - Show /en/page с notice "Also available in English"
  Option C: Auto-translate - Show DE контент (но translated programmatically)

Выбор: Зависит от UX, но нужна опция fallback

Если fallback:
  - Notice должна быть clear: "This page is not yet available in German"
  - Link to available languages
  - Option to contribute/request translation
```

### ✅ Scenario 31: Reverting changes in one locale
```
Content History для EN:
  - v2.0 (current) - Published 2024-02-01
  - v1.5 (previous) - Published 2024-01-25
  - v1.0 (old) - Published 2024-01-10

Content History для RU:
  - v1.0 (current) - Published 2024-02-01
  - (no history - just created)

Админ EN: "Revert to v1.5"
  - EN вернулась на v1.5
  - RU не затронута
  - Версии не синхронизированы

Behavior:
  - История для каждой локали независима
  - Откат в одной НЕ откатывает другие
  - Можно compare версии для одной локали
```

### ✅ Scenario 32: SEO metadata per locale
```
/en/page:
  - title: "Welcome to our store"
  - description: "Best products online"
  - og:image: english-hero.jpg

/ru/page:
  - title: "Добро пожаловать в наш магазин"
  - description: "Лучшие товары онлайн"
  - og:image: russian-hero.jpg (может быть другое!)

/de/page:
  - title: "Willkommen in unserem Shop"
  - description: "Beste Produkte online"
  - og:image: german-hero.jpg (может быть другое!)

Behavior:
  - SEO метаданные полностью locale-specific
  - Разные og:images для разных локалей
  - Разные descriptions для SEO
  - hreflang tags должны быть правильные
```

### ✅ Scenario 33: Concurrent multi-user editing
```
Scenario:
  - Editor1 редактирует /en/page
  - Editor2 редактирует /ru/page
  - Editor3 редактирует /de/page
  - Все одновременно на одном сайте

Behavior:
  - Нет conflicts (разные locales = разные БД records)
  - Autosave для каждого независимо
  - Все видят друг друга через "who's editing" indicator
  - Публиковать можно независимо
  
Но проблема:
  - Если editor4 меняет структуру (добавит новый блок)
  - Это может конфликтить с работой editor1, 2, 3
  - Нужна либо lock на уровне сайта, либо merge strategy
```

### ✅ Scenario 34: Exporting content by locale
```
Admin action: "Export RU content as JSON/CSV"

Export RU:
```json
{
  "locale": "ru",
  "exportDate": "2024-02-01",
  "blocks": [
    { "id": "hero", "title": "...", "description": "..." },
    { "id": "products", "items": [...] }
  ]
}
```

Behavior:
  - Можно экспортировать каждую локаль отдельно
  - Потом import в другой сайт или обработка
  - Модульный: экспортировать только нужные блоки
```

### ✅ Scenario 35: Language-specific analytics
```
Analytics dashboard:
  - Total visitors: 10,000
  - By language:
    - /en: 6,000 (60%)
    - /ru: 3,000 (30%)
    - /de: 1,000 (10%)

Per-locale metrics:
  - /en/page: 1,200 views, 45% conversion
  - /ru/page: 800 views, 35% conversion
  - /de/page: 200 views, 50% conversion

Behavior:
  - Analytics должны быть segmented по locale
  - Можно сравнивать эффективность разных языков
  - Decisions based on data: какой язык важнее
```

### ✅ Scenario 36: Disabled/archived locales
```
Content Locales:
  - en (active)
  - ru (active)
  - de (archived) - старый контент, не удаляем но не показываем

Status: archived

Behavior:
  - /de/page возвращает 404 или redirect на /en
  - /de/page НЕ в publicLocales
  - Админ может видеть /de/page в draft/edit mode
  - Но публика не видит
  - Разница от "delete": данные сохранены, можно восстановить
```

---

## DX Сценарии (для разработчиков)

### 🛠️ DX 1: Типизированные locale codes
```typescript
// ✅ ХОТЕЛОСЬ БЫ
type SiteLocale = 'en' | 'ru' | 'de'; // не строка, а union
const currentLocale: SiteLocale = 'en';

// ✅ ХОТЕЛОСЬ БЫ с валидацией
const validateLocale = (code: string): code is SiteLocale => {
  return ['en', 'ru', 'de'].includes(code);
};

// ✅ ХОТЕЛОСЬ БЫ
const getLocaleName = (code: SiteLocale): string => {
  const names: Record<SiteLocale, string> = {
    en: 'English',
    ru: 'Russian',
    de: 'German',
  };
  return names[code];
};
```

### 🛠️ DX 2: Locale-specific UI rendering
```typescript
// ✅ ХОТЕЛОСЬ БЫ
export const LocaleSpecificComponent = () => {
  const i18n = usePhotonI18n();
  
  return (
    <>
      {i18n.contentLocale === 'ar' && <RTLWrapper>...</RTLWrapper>}
      {i18n.contentLocale === 'en' && <LTRWrapper>...</LTRWrapper>}
      
      {/* Or with locale-specific rendering */}
      {match(i18n.contentLocale)
        .with('ar', () => <ArabicLayout />)
        .with('en', () => <EnglishLayout />)
        .with('ru', () => <RussianLayout />)
        .exhaustive()}
    </>
  );
};
```

### 🛠️ DX 3: Validating locale in server actions
```typescript
// ✅ ХОТЕЛОСЬ БЫ
export const publishLocale = async (locale: string) => {
  // Validate immediately
  if (!photonApp.isValidLocale(locale)) {
    throw new Error(`Invalid locale: ${locale}`);
  }
  
  // Type-safe after validation
  const validLocale = locale as ValidLocale;
  // ... proceed
};
```

### 🛠️ DX 4: Interface locale in server components
```typescript
// ✅ ХОТЕЛОСЬ БЫ
export const AdminHeader = async () => {
  const interfaceLocale = getInterfaceLocale(); // 'en', 'ru', or 'de'
  const messages = getMessages(interfaceLocale);
  
  return <header>{messages.adminTitle}</header>;
};

// Vs current (hardcoded fallbacks)
```

### 🛠️ DX 5: Creating locale-aware utilities
```typescript
// ✅ ХОТЕЛОСЬ БЫ
const withLocaleContext = <T,>(fn: (locale: string) => T) => {
  return (locale: string) => {
    validateLocale(locale);
    return fn(locale);
  };
};

const fetchProductsByLocale = withLocaleContext((locale) => {
  return fetch(`/api/products?locale=${locale}`);
});

// Type-safe, validated at boundary
```

### 🛠️ DX 6: Fallback chain for content
```typescript
// ✅ ХОТЕЛОСЬ БЫ
const getLocalizedField = (block: Block, locale: string, fieldName: string) => {
  const fieldValue = block[locale]?.[fieldName];
  
  // Fallback chain: current locale → default locale → empty
  if (fieldValue !== undefined) return fieldValue;
  if (locale !== defaultLocale) {
    return block[defaultLocale]?.[fieldName];
  }
  return '';
};
```

### 🛠️ DX 7: Locale-specific caching
```typescript
// ✅ ХОТЕЛОСЬ БЫ
const getCachedProducts = cache(async (locale: string) => {
  validate(locale);
  return fetch(`/api/products?locale=${locale}`);
  // Cache key includes locale automatically
});

// Calls with different locales create different cache entries
await getCachedProducts('en'); // Cache miss
await getCachedProducts('ru'); // Cache miss (different locale)
await getCachedProducts('en'); // Cache hit
```

### 🛠️ DX 8: Module initialization with locales
```typescript
// ✅ ХОТЕЛОСЬ БЫ
export const createCommerceModule = () => ({
  name: 'commerce',
  
  initialize: async (ctx: ModuleContext) => {
    // Module has access to all site locales
    const availableLocales = ctx.site.i18n.locales;
    
    // Module can use them
    for (const locale of availableLocales) {
      await preloadProductsForLocale(locale.code);
    }
  },
  
  // But module does NOT register locales
  // It just adapts to what exists
});
```

### 🛠️ DX 9: Locale-specific block rendering
```typescript
// ✅ ХОТЕЛОСЬ БЫ
interface BlockRenderer<T> {
  render: (props: T, locale: string) => ReactNode;
  
  // Optional locale-specific logic
  getDefaultPropsForLocale?: (locale: string) => Partial<T>;
  getRTLAdjustments?: (locale: string) => CSSProperties;
}

// Usage
const HeroBlockRenderer: BlockRenderer<HeroProps> = {
  render: (props, locale) => <Hero {...props} />,
  getRTLAdjustments: (locale) => 
    locale === 'ar' ? { direction: 'rtl' } : {},
};
```

### 🛠️ DX 10: Locale validation middleware
```typescript
// ✅ ХОТЕЛОСЬ БЫ
const withLocaleValidation = (handler: Handler) => {
  return async (req: Request) => {
    const locale = getLocaleFromRequest(req);
    
    if (!photonApp.isValidLocale(locale)) {
      return new Response('Invalid locale', { status: 400 });
    }
    
    // Pass validated locale to handler
    return handler(req, locale);
  };
};
```

---

## UX Сценарии (для администраторов/редакторов)

### 👥 UX 1: Locale switcher в интерфейсе
```
Current state: редактируем /en/page

UI - Content Locale Switcher:
  ┌─────────────────────────┐
  │ English (EN) ▼          │  ← Текущая
  └──────┬──────────────────┘
         │
         ├─ English (EN) ✓
         ├─ Russian (RU)
         └─ German (DE) 👁️ (draft, не опубликовано)

При клике на RU:
  - URL меняется: /en/page → /ru/page
  - Контент загружается для RU
  - Админ редактирует RU версию
  
При клике на DE:
  - URL меняется: /en/page → /de/page
  - DE в draft режиме (notice: "This version is in draft")
  - Админ может редактировать или publish
```

### 👥 UX 2: Interface locale preferences
```
Current state: interface на EN

UI - Interface Language Selector:
  ┌─────────────────────────┐
  │ Interface: English ▼    │
  └──────┬──────────────────┘
         │
         ├─ English
         ├─ Russian
         └─ German

При клике на Russian:
  - Все кнопки/labels на интерфейсе меняются на RU
  - Но URL (локаль контента) не меняется
  - Админ может редактировать EN контент через RU интерфейс
```

### 👥 UX 3: Locale status indicators
```
Locale list in sidebar:

┌─ Content Locales
│  ├─ 🟢 English (en) - DEFAULT
│  │    Active, 1,245 views/month
│  │    Last edited: 2 hours ago
│  │
│  ├─ 🟢 Russian (ru)
│  │    Active, 890 views/month
│  │    Last edited: 15 minutes ago
│  │    ⚠️ 3 blocks incomplete
│  │
│  ├─ 🟡 German (de)
│  │    Draft, 0 views
│  │    Last edited: 1 day ago
│  │    ❌ 8 blocks incomplete
│  │    [Publish] [Discard] [Delete]
│  │
│  └─ 🔒 French (fr)
│     Archived, not visible
```

### 👥 UX 4: Quick locale management modal
```
Admin clicks: "Manage Languages"

Modal opens:

┌──────────────────────────────────┐
│ Site Languages                   │ ✕
├──────────────────────────────────┤
│                                  │
│ Active Languages                 │
│ □ English (en)     [Default]     │
│ □ Russian (ru)                   │
│ □ German (de)                    │
│                                  │
│ Draft Languages                  │
│ □ French (fr)      [Edit] [Pub]  │
│                                  │
│ Add Language ▼                   │
│  └─ (Dropdown with available)    │
│     - Spanish (es)               │
│     - Italian (it)               │
│     - Portuguese (pt)            │
│                                  │
│              [Cancel] [Save]     │
└──────────────────────────────────┘
```

### 👥 UX 5: Bulk publish all locales
```
Admin at /en/page in draft mode

Action: "Publish page"
  - For this locale only: [Publish]
  - For ALL locales: [Publish All]

Click "Publish All":
  Dialog: "Publish to all active locales?
    - en (default)
    - ru
    - de (draft → will become active)
    [Cancel] [Publish All]"

Result:
  - All locales: draft → active
  - All URLs available publicly
  - Notification: "Published to 3 languages"
```

### 👥 UX 6: Translation status dashboard
```
┌─────────────────────────────────────┐
│ Translation Status by Locale        │
├─────────────────────────────────────┤
│                                     │
│ English (en)       ████████████ 100%│
│ Russian (ru)       ████████░░░░  75% │
│ German (de)        ████░░░░░░░░  30% │
│ French (fr)        ░░░░░░░░░░░░   0% │
│                                     │
│ Incomplete blocks:                  │
│ - ru: 3 blocks                      │
│ - de: 8 blocks                      │
│ - fr: 15 blocks                     │
│                                     │
│ [View Details] [Show Missing]       │
└─────────────────────────────────────┘
```

### 👥 UX 7: Missing translation indicators
```
На странице RU редактирования:

Block: "Product Gallery"
Content:
  ┌──────────────────────────────┐
  │ ⚠️ Not translated yet        │
  │                              │
  │ Copy from English version?   │
  │ [Copy] [Skip] [Edit] [Auto]  │
  │                              │
  │ English version:             │
  │ "Discover our latest..."     │
  └──────────────────────────────┘

Admin options:
  - Copy EN → RU (as draft)
  - Skip (leave empty)
  - Manually edit now
  - Auto-translate (if available)
```

### 👥 UX 8: Preview mode for each locale
```
Admin action: [Preview] dropdown

Options:
  ├─ Preview on site
  │  └─ (Opens /preview?locale=en&token=...)
  │
  ├─ Preview by locale
  │  ├─ English (en)
  │  ├─ Russian (ru) - Draft version
  │  ├─ German (de) - Draft version
  │  └─ French (fr) - Not started
  │
  └─ Publish preview (share link)
     └─ (Public preview before publishing)
```

### 👥 UX 9: Scheduling by locale
```
Publish dialog for RU:

Current status: Draft

Schedule publishing:
  ☐ Publish immediately
  ☑ Schedule for later
    
Date: [Feb 01, 2024]
Time: [18:00 UTC]

Other locales:
  - en (active) - no change
  - de (draft) - can also schedule?
    [Sync timing] (publish all at same time)

[Cancel] [Schedule]
```

### 👥 UX 10: Comparing locales
```
Admin action: [Compare] (when in locale switcher)

Comparison view:
┌─────────────────────┬─────────────────────┐
│ English (en)        │ Russian (ru)        │
├─────────────────────┼─────────────────────┤
│ Hero Title:         │ Hero Title:         │
│ "Welcome to Shop"   │ "Добро пожаловать" │
│                     │                     │
│ [Same as EN?]       │ [Different]         │
│ Last edit: 2h ago   │ Last edit: 15m ago  │
├─────────────────────┼─────────────────────┤
│ Product Block:      │ Product Block:      │
│ ✓ Complete          │ ⚠️ Missing 2 items  │
│ [Show Diff]         │ [Copy from EN]      │
└─────────────────────┴─────────────────────┘

Navigation: [Previous Block] [Next Block]
```

### 👥 UX 11: Locale-specific notifications
```
Scenario: Admin редактирует EN

Notification:
  "Your colleague (Maria) is now editing Russian (ru)
   Same page, different language
   [View her changes] [Collaborate]"

If conflict (both editing same block):
  "⚠️ Warning: You're both editing Product Block
   EN version (you): "Price: $99"
   RU version (Maria): "Price: ₽6,999"
   
   These are independent, but structure changed.
   [View structure] [Merge] [Keep separate]"
```

### 👥 UX 12: Mobile locale switcher
```
Mobile header:

[☰ Menu] [Logo] [Language]

Click [Language]:
  ┌───────────────────────────┐
  │ Select Language           │
  ├───────────────────────────┤
  │ [🔍 Search...]            │
  │                           │
  │ 🌍 Popular                │
  │  - English (en)           │
  │  - Russian (ru)           │
  │  - German (de)            │
  │                           │
  │ 🌏 By Region              │
  │  Europe ▶                 │
  │  Asia ▶                   │
  │  Americas ▶               │
  │                           │
  │ [About translations...]   │
  └───────────────────────────┘
```

### 👥 UX 13: Locale-specific help & guidance
```
When editing draft locale (DE):

Info box at top:
  ℹ️ German version is in draft
  
  - Not visible to the public yet
  - [Publish] when ready
  - Need help? [Show missing blocks]
  - [Copy from English] to get started

Language-specific tips:
  📝 Tips for German:
    - Use formal German (Sie, not du)
    - Character limit: 80 (shorter than English)
    - Target audience: Germany, Austria, Switzerland
```

### 👥 UX 14: Rollback per locale
```
Admin at RU version history:

Version history:
  ▪ v2.0 (current) - Published 2024-02-01
    "Updated product descriptions"
  
  ▪ v1.5 (previous) - Published 2024-01-25
    "Fixed translations"
    [Restore to this version]
    
  ▪ v1.0 (initial) - Published 2024-01-10
    "Initial Russian content"
    [Restore to this version]

Note: "This will only affect Russian version.
      English and other languages won't be affected."
```

### 👥 UX 15: Content inheritance options
```
When adding new locale (copying from existing):

┌──────────────────────────────────────┐
│ Create German (de) Version           │
├──────────────────────────────────────┤
│                                      │
│ Copy from:                           │
│ ○ English (en) ← Default             │
│ ○ Russian (ru)                       │
│ ○ Start fresh (empty)                │
│                                      │
│ After copying:                       │
│ ☑ Mark blocks as "needs translation" │
│ ☑ Lock structure (prevent changes)   │
│ ☐ Auto-translate content             │
│                                      │
│         [Cancel] [Create]            │
└──────────────────────────────────────┘
```

---

## Decision Matrix
```
Content Locales: [en, ru, de, fr, es, it, pt, ja, zh, ko, ar, he, ... 50 всего]
Interface Locales: [en, ru, de, fr, es]

Questions:
  - Как это влияет на performance?
  - Locale switcher UI?
  - Routing?
  
Decision:
  - Routing: next-intl должен справляться
  - UI: можно группировать по регионам (показать dropdown)
  - Storage: site.settings.locales - просто JSON array, OK
  - Messages: отдельный файл для каждого interface locale, OK
  - Потом: может быть lazy-load messages если много
```

---

## Decision Matrix

### Content & Interface Locale Decisions

| Сценарий | Решение | Статус | Приоритет |
|----------|---------|--------|-----------|
| Empty content locales | ❌ Не допускаем | MUST HAVE | P0 |
| Все locales draft | ✅ OK (админ может работать) | OK | P1 |
| Interface locale не в content | ✅ OK (админ может выбрать любой UI язык) | OK | P1 |
| Удалить default locale | ❌ Error (нужно сменить default первым) | VALIDATION | P0 |
| Content locale не нужен для модуля | ✅ Модули адаптируются к доступным | OK | P1 |
| Interface locale switch меняет URL | ❌ НЕ меняет (это разные концепции) | DESIGN | P0 |
| Fallback на default | ✅ /page без prefix использует default | OK | P0 |
| Concurrent edits разных locales | ✅ Независимые records, OK | OK | P1 |
| RTL языки | ✅ Передаём direction в контекст | FUTURE | P2 |
| 50+ languages | ✅ Должно работать, потом optimize | SCALE | P2 |

### Happy Path Decisions

| Сценарий | Решение | Статус | Реализация |
|----------|---------|--------|------------|
| Monolingual | 1 locale по умолчанию | MVP | Базовая |
| Bilingual с preference | Админ выбирает interface язык | MVP | Сессия/профиль |
| Multilingual (5+ языков) | Группировать UI по регионам | V1 | UI/UX |
| Gradual rollout | Draft status для новых языков | MVP | БД поле |
| Copy content between locales | Копировать структуру + текст | V1 | Server action |
| Bulk publish all locales | Одна операция на все | V1 | Server action |
| Scheduling by locale | Разные times для разных языков | V2 | Background job |
| Locale-specific blocks | Разная структура per locale | MVP | БД design |
| Preview по локалям | /preview?locale=X | MVP | Route |
| Version history per locale | Независимая история | MVP | БД structure |

### UX/Admin Decisions

| Сценарий | Решение | Статус | MVP |
|----------|---------|--------|-----|
| Locale switcher | Dropdown в UI | ✅ | YES |
| Interface language selector | Отдельный от content locale | ✅ | YES |
| Status indicators (active/draft) | Визуальные иконки + labels | ✅ | YES |
| Incomplete content warnings | ⚠️ блоки помечены как не готовы | ✅ | YES |
| Bulk locale management modal | Admin panel для add/delete/publish | ✅ | YES |
| Translation progress % | Dashboard с completion % | ❌ | NO (V1) |
| Mobile locale switcher | Sheet/modal с search | ✅ | BASIC |
| Locale comparison | Side-by-side view разных языков | ❌ | NO (V1) |
| Auto-translate option | Programmatic translation | ❌ | NO (V2) |
| Content inheritance UI | Copy from option when creating | ✅ | YES |

### Performance & Scale Decisions

| Сценарий | Решение | Статус |
|----------|---------|--------|
| Locale-specific caching | Cache key includes locale | ✅ |
| Lazy-load messages | Load only needed interface locale | V1 |
| Font/CSS per locale | RTL/LTR separate | V1 |
| 20+ languages performance | Monitor, optimize if needed | V1 |
| Concurrent edits (same block) | Merge strategy TBD | V2 |
| Large-scale syncing | Batch operations | V2 |

### SEO & Discovery Decisions

| Сценарий | Решение | Статус |
|----------|---------|--------|
| hreflang tags | App генерирует из publicLocales | V1 |
| Accept-Language detection | Предложить preferred locale | V1 |
| Locale preference persistence | localStorage + cookie | MVP |
| sitemap.xml per locale | Отдельные URL's per locale | V1 |
| Meta descriptions per locale | Locale-specific SEO | MVP |

### Fallback & Error Decisions

| Случай | Решение | Статус |
|--------|---------|--------|
| /de/page (де draft) | Option A: 404, Option B: Fallback EN | **CHOOSE: TBD** |
| /xyz/invalid-code | 404 + validate in routing | MVP |
| Deleted locale (hard delete) | Данные удалены, нет recovery | DECISION |
| Module requires unsupported locale | Ignore, work with available | MVP |
| Default locale deleted (error) | Prevent, require change first | MVP |

---

## Implementation Roadmap

### MVP (Phase 1) - Основная функциональность
```
Priority: Core feature completeness
Timeline: 4-6 weeks
```

**Must Have:**
- [ ] Content locales в БД (`site.settings.locales`)
- [ ] Interface locales константа в app
- [ ] Locale switcher UI (dropdown)
- [ ] Interface language selector (separate)
- [ ] Routing валидация (next-intl с локалями из БД)
- [ ] Fallback на default locale для /page без prefix
- [ ] Draft vs active статусы
- [ ] Status indicators (иконки, labels)
- [ ] Validation: no empty list, no last-active deletion
- [ ] Error messages при нарушении правил
- [ ] Basic mobile UX (тесный switcher)

**Tests:**
- [ ] Unit: locale validation, filtering
- [ ] Integration: routing with different locales
- [ ] E2E: switching between locales preserves data

**Deliverables:**
- [ ] Сайт может быть monolingual или multilingual
- [ ] Админ может переключаться между локалями
- [ ] Публичный сайт показывает правильные версии
- [ ] Draft локали скрыты от публики

---

### V1 (Phase 2) - Admin & UX Улучшения
```
Priority: Admin experience, workflow optimization
Timeline: 3-4 weeks (после MVP)
```

**Plan (V1, binding):**
- [x] Default-locale-always-active + cannot-delete invariants (foundational)
- [ ] Hreflang generation in `@init/seo` (active only on public, all on admin)
- [ ] Cookie-based locale persistence (next-intl native if available)
- [ ] Public bundle locale isolation — only user's active locale messages
- [ ] Translatability metadata: instance-level flag, default text=translatable, image=not, configurable via context menu (init UI shadcn ContextMenu)
- [ ] Missing translation warnings: inline i18n icon + locale tooltip; settings toggle to disable; explicit "mark as translated" via context menu
- [ ] Translation completeness % — Settings panel + content lang switcher in admin top panel, admin-only, cached 1-5 min, manual recompute button
- [ ] Bulk publish all draft locales — Settings only, modal with checkboxes, best-effort, atomicity per locale
- [ ] Copy content per-page + per-block (uses translatability metadata to choose what to copy)
- [ ] SEO per locale — full set (title/description/og/twitter/JSON-LD) integrated through `@init/seo` template chain (global → resource → instance), `og:image` does NOT vary per locale, fallback respects `settings.fallbackLocale`
- [ ] Mobile locale switcher: alphabetical, search modal at 8+ locales, top "recently used" (localStorage, last 3)
- [ ] Analytics events: `page_view` (with locale), `locale_switch`, `interface_locale_switch` — provider-agnostic emit

**Out of V1 (deferred to V1.5 or dropped):**
- ~~Quick manage languages modal~~ — kept in Settings only, dropped from header
- ~~Preview per locale~~ — V1.5; for V1 just content-lang switcher in top panel
- ~~Version history per locale~~ — workflow handled by branches; per-locale rollback not in scope
- ~~Locale comparison view (side-by-side)~~ — V1.5
- ~~Concurrent editing UI~~ — works because of branches, no extra UI
- ~~Open Graph per locale images~~ — by decision, og:image is locale-agnostic
- ~~Accept-Language redirect~~ — replaced by cookie-based persistence (next-intl)
- ~~localStorage persistence~~ — replaced by cookie

**Performance (V1):**
- [ ] Public bundle imports only the user's active-locale messages (critical)
- [ ] Resolved-page cache key includes locale

---

### V2 (Phase 3) - Advanced Features
```
Priority: Enterprise workflows, automation
Timeline: Later (low priority initially)
```

**Advanced:**
- [ ] Scheduling publication per locale (different dates)
- [ ] Translation workflow (draft → review → approve → publish)
- [ ] Role-based per-locale permissions
- [ ] Auto-translate option (integration with API)
- [ ] Regional variants support (en-US, en-GB, zh-Hans, zh-Hant)
- [ ] Locale-specific block customization
- [ ] Fallback chain configuration (de → en → default)
- [ ] Archived locales status
- [ ] Export/import per locale
- [ ] Translation API integration
- [ ] Content inheritance rules (master-detail pattern)

**Performance:**
- [ ] RTL language optimization (CSS, fonts)
- [ ] Regional resource loading (fonts, images)
- [ ] 50+ language optimization

---

## Critical Decisions to Make

### 🔴 DECISION 1: Fallback strategy for draft locales
```
Scenario: User requests /de/page, but DE is draft

Option A (Conservative - 404):
  - Return 404: "Page not available in German"
  - User must switch to active language
  - Pro: Clear, admin controls what's public
  - Con: Bad UX for users

Option B (Helpful - Auto-fallback):
  - Return EN content (default locale)
  - Show notice: "Viewing in English"
  - Pro: Better UX
  - Con: Unexpected content if user expects DE

Option C (Configurable):
  - Admin chooses per site
  - Default: Option A (404)
  - Can enable Option B if desired
  
👉 RECOMMEND: Option C (Configurable), default Option A
```

### 🔴 DECISION 2: Can admin choose any interface locale or just INTERFACE_LOCALES?
```
Scenario: App supports EN, RU interface
But admin wants DE interface

Option A (Fixed):
  - Only EN, RU available
  - No option to choose others
  - Admin forced to use EN or RU

Option B (Free choice):
  - Admin can choose any code
  - If translations missing → show in EN
  - More flexible but messy

Option C (Whitelist):
  - INTERFACE_LOCALES defines what's available
  - Admin chooses from that list
  - Clean, clear boundaries
  
👉 RECOMMEND: Option C (Whitelist)
```

### 🔴 DECISION 3: Should interface locale change affect URL?
```
Scenario: User at /ru/page, switches interface to EN

Option A (URL stable):
  - Stays at /ru/page
  - UI becomes EN
  - Content is still RU

Option B (URL changes):
  - Redirects to /en/page
  - Both UI and content become EN

👉 RECOMMEND: Option A (URL stable)
Why: interface locale ≠ content locale. They're independent.
```

### 🔴 DECISION 4: Regional locale variants support?
```
Question: Should we support en-US, en-GB, zh-Hans, ar-SA?

Option A (Simple - only language codes):
  - Support: en, ru, de, ja, ar
  - Not: en-US, en-GB, zh-Hans
  - URLs: /en/page, /ru/page
  - Simple, clear, no complexity

Option B (Full variants):
  - Support: en, en-US, en-GB, zh-Hans, zh-Hant
  - URLs: /en/page, /en-us/page
  - Complex, flexible, more options

Option C (Hybrid):
  - Default: simple codes (en, ru)
  - Option to use variants if needed
  - Stored as: en_us (normalized underscore)
  - URLs: /en_us/page (SEO friendly if kebab)
  
👉 RECOMMEND: Option A (Simple) for now
Can expand to Option C later if needed.
```

### 🔴 DECISION 5: Hard delete vs soft delete for locales?
```
When admin deletes a locale:

Option A (Hard delete):
  - Все данные удалены
  - Нельзя восстановить
  - Чистая БД, но рискованно

Option B (Soft delete - Archived):
  - Помечена как archived/deleted
  - Данные сохранены
  - Можно восстановить
  - Занимает место, но безопаснее

Option C (Soft delete with cleanup):
  - Archived по умолчанию
  - Админ может "permanently delete" через separate action
  - Защита от случайного удаления
  
👉 RECOMMEND: Option C (Soft delete with cleanup period)
```

### 🔴 DECISION 6: Module-level locale requirements?
```
Question: Может ли модуль заявить "я нужу EN, RU, DE"?

Option A (No requirements):
  - Модули просто используют доступные
  - При инициализации проверяют что есть
  - Graceful degradation если локали не совпадают

Option B (Hard requirements):
  - Модуль: supportedLocales: ['en', 'ru', 'de']
  - Фейл на init если не все есть
  - Строгие требования

Option C (Soft warnings):
  - Модуль объявляет preferences
  - Log warning если не все есть
  - Но продолжает работать

👉 RECOMMEND: Option A (No requirements)
Why: Модули не должны контролировать locales. Site владеет.
```

### 🔴 DECISION 7: Locale code format validation
```
What locale codes do we support?

Option A (Strict - language only):
  - Format: [a-z]{2}
  - Examples: en, ru, de, ja, zh
  - No regional variants

Option B (Flexible - language + region):
  - Format: [a-z]{2}(_[a-z]{2})?
  - Examples: en, en_us, zh_hans, pt_br
  - With underscore for variants

Option C (Permissive):
  - Accept anything that looks reasonable
  - Normalize later
  - Flexible but error-prone

👉 RECOMMEND: Option B (Flexible)
Format: [a-z]{2}(_[a-z]{2})?
Normalize input: lowercase, replace - with _
```

---

## Open Questions (To Be Decided)

1. **Locale preference persistence**: Should be in localStorage/cookie vs database profile?
   - MVP: localStorage only
   - Later: sync with user profile if logged in

2. **Multiple default locales?** Can site have multiple defaults or only one?
   - DECISION: Only ONE default locale
   - Other active locales are equal priority

3. **Locale-specific blocks**: Should different locales allow different block structure?
   - Current: YES (each locale can have different blocks)
   - DECISION: Confirm this is intended design

4. **Publishing workflow**: Should all locales publish together or independently?
   - DECISION: Independently (but bulk publish available)
   - Option: Require same structure across locales (more restrictive)

5. **Content sync strategy**: Master-detail pattern?
   - DECISION: Each locale independent
   - Option: Some fields "sync from master" (more complex)

6. **Performance thresholds**: At what point do we need optimization?
   - DECISION: 20+ languages start showing issues
   - Plan: Lazy-load, virtualize UI lists at 50+

7. **Mobile UX for 20+ languages**: How to present?
   - DECISION: Search + grouped by region
   - Option: Expandable regional groups

8. **Concurrent editing**: What happens if two admins edit same block different locales?
   - DECISION: Should be fine (different DB records)
   - Watch: If site structure changes (blocks added) - merge conflict

9. **Automated translations**: Should we integrate with translation API?
   - DECISION: V2 feature, not MVP
   - Option: Leave hooks for future integration

10. **SEO & hreflang**: Who generates? Photon or app?
    - DECISION: App generates using publicLocales data
    - Photon provides: locale list, isDefault, status

---

## Metrics & Success Criteria

### MVP Success Metrics
- [ ] All locale switcher actions work correctly
- [ ] Draft locales hidden from public site
- [ ] URL routing respects current locale
- [ ] Fallback works for /page without locale prefix
- [ ] Admin can edit multiple locales without data loss
- [ ] Performance: page load < 2s even with 10 locales
- [ ] Mobile: locale switcher usable on all screen sizes
- [ ] Type safety: locale codes validated at compile time (TS)

### V1 Success Metrics
- [ ] Admin can bulk publish 5+ locales in one action
- [ ] Translation completeness visible at a glance
- [ ] Preview works for all locale versions
- [ ] Version history trackable per locale
- [ ] Accept-Language header respected for fallback
- [ ] Search works across locales with language filter
- [ ] Analytics segmented by language
- [ ] SEO metadata correct per locale

### V2 Success Metrics
- [ ] Scheduling works for different publication dates
- [ ] Auto-translate reduces manual work by 50%+
- [ ] Role-based per-locale permissions enforced
- [ ] 50+ languages performance ≤ 1s page load
- [ ] Regional variants (en-US vs en-GB) fully supported
- [ ] Migration tools for changing site structure across locales

---

## Risk Mitigation

### Risk 1: Data Loss on Locale Deletion
**Mitigation:**
- [ ] Soft delete (archive) not hard delete
- [ ] 30-day retention period before permanent deletion
- [ ] Backup before any deletion
- [ ] Audit log of deletions

### Risk 2: Concurrent Edit Conflicts
**Mitigation:**
- [ ] Each locale separate DB record
- [ ] Last-write-wins for same block in different locales
- [ ] Structure lock if editing blocks (for now)
- [ ] Merge preview before publishing

### Risk 3: Draft Locale Published by Mistake
**Mitigation:**
- [ ] Confirmation dialog for draft locales
- [ ] Warning badges in UI
- [ ] Audit log of who published when
- [ ] Rollback capability

### Risk 4: Performance Degradation with Many Locales
**Mitigation:**
- [ ] Lazy-load locale list in dropdown (50+ languages)
- [ ] Search field for language selection
- [ ] Caching per locale
- [ ] CDN strategy per region
- [ ] Monitor metrics at 10, 20, 50 locale thresholds

### Risk 5: SEO Issues (Wrong hreflang)
**Mitigation:**
- [ ] Validate hreflang generation
- [ ] Test with Google Search Console
- [ ] Document SEO best practices
- [ ] Provide hreflang helper functions
