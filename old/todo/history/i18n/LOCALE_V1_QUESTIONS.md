# LOCALE V1 — Questions for Vlad

Цель документа: собрать твои ответы на ключевые product/UX/архитектурные вопросы по каждой фиче V1, чтобы я мог продолжить в автономном режиме без догадок. На каждый вопрос есть **Default** — если он подходит, можно просто написать "default" или ничего, и я возьму его.

Формат ответа: можешь править этот файл напрямую, или ответить списком `1.1 = A, 1.2 = default, ...` в чате.

---

## 0. Cross-cutting / инфраструктура

### 0.1 Канонический репозиторий для исходников пакетов

`demo/pkg/` — симлинк на `/home/user/rx/pkg/` где `.gitignore = *`. Мои правки в `pkg/npm/photon-foundation/...` не отслеживаются нигде. Где правильно коммитить эти изменения?

- **A**: В `/home/user/rx` — снять `*` из gitignore для `pkg/`, коммитить туда
- **B**: Перенести `demo/pkg` обратно в этот репо как реальные файлы (уйти от симлинка)
- **C**: У пакетов есть отдельный repo, я просто не знаю путь — скажи где
- **D**: Не коммитить, работаем поверх симлинка пока (риск: при `pnpm install --force` или ребуте rx это потеряется)

**Default**: D (не блокировать V1, разобраться потом). Скажи если не так.

Response: не убирай симлинк. У каждого пакета свой git. Если нет то инициализируй. В него и комить. В demo / tests пакеты подключаются через file: поэтому нужно билдить пакеты и делать pnpm i --force на фронте чтобы подхватить изменения в пакетах.

### 0.2 Где запускать тесты пакетов?

В `settings-photon` нет ни `tsx`, ни test-script в `package.json`. Тесты пришлось гонять через `tsx` из `tests/nextjs/node_modules/.bin/`.

- **A**: Добавить `tsx` в devDeps каждого пакета + `"test": "tsx --test src/**/*.test.ts"` script
- **B**: Один общий `pnpm-workspace`-script сверху
- **C**: Тесты только на уровне `tests/nextjs/` (e2e + contract), unit-тесты не нужны

**Default**: A. Каждый пакет отвечает за свои тесты, единая команда `pnpm test` в каждом.

Response: use default

---

## 1. Bulk publish all locales

Сценарий: одна кнопка «Publish all draft locales». LOCALE_SCENARIOS Scenario 13 + UX 5.

### 1.1 Где живёт кнопка?

- **A**: В Studio toolbar (рядом с обычным Publish)
- **B**: В Settings → Locales panel
- **C**: Отдельный action в command palette / shortcut (Cmd+Shift+P)
- **D**: Все три

**Default**: A + B (toolbar для скорости, Settings для дискаверабилити)

Response: только B - я не буду часто публиковать draft locales, а некоторые не воспользуются этой функцией никогда. Поэтому функцилнал нужен, но его надо поместить чисто в настройки, не захламлять место на tollbar

### 1.2 Что считать «to publish»?

- **A**: Все locale в статусе `draft` → переключить в `active`
- **B**: Все locale + опубликовать pending revision на каждой
- **C**: Только те, где есть pending revision (draft статус не трогаем)

**Default**: B — bulk publish = «выкатить всё что готово, поднять draft в active».

Response: use default

### 1.3 Подтверждение

- **A**: Modal со списком «следующие локали будут опубликованы: …», с чекбоксами, можно снять выбор
- **B**: Сразу публикуем без confirm
- **C**: Inline preview без modal, кнопка Confirm

**Default**: A с чекбоксами (опубликовать = деструктивное-ish действие, нужен confirm).

Response: use default

### 1.4 Что если у одной локали нет revision?

- **A**: Skip silently
- **B**: Показать в списке как «no changes», disabled чекбокс
- **C**: Считать ошибкой, показать warning

**Default**: B (явность).

Response: а как такое возможно? Разве revision не привязывается к профилю в целом? Или у меня устаревшие знания? делай как знаешь, use default

### 1.5 Atomicity

- **A**: All-or-nothing: если хоть одна не публикуется, откатываем все
- **B**: Best-effort: публикуем что получилось, остальное repor в error toast

**Default**: B — пользователь видит что прошло/что нет, может ретрай только failed.

Response: use default

---

## 2. Copy content between locales

Сценарий: «Скопировать всю EN-структуру в DE как стартовую точку для перевода». Scenario 12.

### 2.1 Гранулярность

- **A**: Копировать весь сайт (все страницы)
- **B**: Per-page: на каждой странице кнопка «Copy from <other locale>»
- **C**: Per-block: внутри редактора блока, в его контекстном меню
- **D**: Все три уровня

**Default**: B + C (страница и блок). Полный сайт — слишком грубо для повседневного юза.

Response: use default

### 2.2 Что копируется?

- **A**: Только текст (translatable fields), структура остаётся той что в target locale
- **B**: Полный clone: структура + контент. Перезаписывает target
- **C**: Merge: добавить блоки которых нет в target, оставить существующие

**Default**: B при пустом target. Если target не пустой — спросить modal: clone vs merge vs cancel.

Response: use default

### 2.3 Translatable fields detection

Photon i18n уже знает какие поля переводимые? Или нужно как-то конфигурить?

- **A**: Уже знает (через i18n-meta в block schema) — копировать только эти
- **B**: Не знает — копировать всё, пусть админ переписывает
- **C**: Эвристика по типу поля (string → переводимое, number/boolean → нет)

**Default**: A если есть, иначе B. Скажи как сейчас.

Response: а че ты у меня то это спрашиваешь? Я знаю как оно должно работать в конце, но в душе не ебу что у нас есть а чего нет и что как работает. Эвристики точно не делай. Лучше явный контракт. Даже какой то текст может не переводится. Весь текст по умолчанию translatable, все картинки по умолчанию not translatable. При этом это должно определятся не компонентом а инстансом компонента & шаблоном профиля при создании профиля. На одном сайте title блока может переводиться, на другом у этого же блока title может не переводится. В инспекторе & canvas надо возможность right click на компонент и в контекстном меню в разделе i18n иметь возомжность делать поле translatable / not translatable. Отличия от default должны максимально аккуратно и мелко отображатся в inspector ui.  

### 2.4 Source locale picker

- **A**: Dropdown «from» с list of editable locales
- **B**: Только из default locale (наиболее полная)
- **C**: Из последней опубликованной (smart default)

**Default**: A с pre-selected default locale.

Response: use default

---

## 3. Quick manage languages modal

UX 4. Modal где админ быстро добавляет/удаляет/переставляет локали без захода в полный Settings.

### 3.1 Триггер

- **A**: Кнопка «+» рядом с locale switcher в header
- **B**: «Manage languages» в dropdown locale switcher (последний пункт)
- **C**: Keyboard shortcut

**Default**: B. Меньше визуального шума, дискаверабельно через switcher.

Response: только в settings и нигде больше. Это операция чисто для настройки / крупного обновления. Не для повседневной оперативки. Если у тебя будут схожие дилеммы опирайся на то как часто будет использован функционал. Если это редкий сценарий то убираем с глаз долой куда нибудь поглубже. 

### 3.2 Что в модалке

- **A**: Полный CRUD (= то же что в Settings → Locales, просто в modal)
- **B**: Только Add new + Toggle status (active/draft). Удаление и reorder — в Settings
- **C**: Add + Toggle + Reorder. Удаление — в Settings

**Default**: C. Удаление — destructive, его лучше отдельно в Settings с confirm.

Response: как и в предыдущем чисто в settings операции с locales. В обычном mode только работа с существующими

### 3.3 После добавления locale

- **A**: Сразу переключить редактор на новую локаль (assume админ хочет редактировать)
- **B**: Остаться на текущей, новая появится в switcher как draft
- **C**: Спросить «Edit now?» прямо в modal

**Default**: B. Не воровать фокус.

Response: use default

---

## 4. Translation completeness tracking

UX 6. Показывать % переведённости каждой локали.

### 4.1 Что считаем

- **A**: % от translatable fields, заполненных в данной локали относительно default locale
- **B**: % страниц с какой-либо контентной разницей от default
- **C**: % блоков, помеченных «translated» (явный флаг от админа)

**Default**: A. Самый объективный, не требует ручного маркинга.

Response: A, но не относительно default а относительно того что вообще можно заполнить в целом. Т.е. для сайта норм будет только 100% показатель означающий что пустых полей нет.

### 4.2 Где показываем

- **A**: В Settings → Locales: рядом с каждой локалью «EN: 100%, RU: 87%, DE: 32%»
- **B**: Глобальный бейдж в admin shell
- **C**: На каждой странице badge «92% translated to RU»
- **D**: Все три

**Default**: A + C. B — слишком навязчиво.

Response: Только в settings + в content lang switcher.

### 4.3 Трешхолды для цвета

- **A**: 100% зелёный, 50-99% жёлтый, <50% красный
- **B**: 95+ зелёный, 70-94 жёлтый, <70 красный
- **C**: Без цветов, просто числа

**Default**: B. 95% признаём «полным», у людей всегда чуть-чуть забыто.

Response: use default для settings, для top panel content lang switcher всегда используй просто чуть серый текст без вариаций окрашивания.

### 4.4 Что если default locale изменён

Вопрос: если default locale = EN, и админ добавил новый блок на EN — % у RU должен упасть автоматически?

- **A**: Да, новые источники сразу понижают %
- **B**: Да, но с задержкой / batched recalculation
- **C**: Нет, пересчитывается только при явном action

**Default**: A. Live reflection реальности.

Response: A с кешем на 1-5 минут с возможностью пересчитать прямо сейчас. В любом случае этот поинт должен дергатся только в admin бандле. На public сайте это вообще не должно вызыватся, надеюсь для тебя это было логично. 

---

## 5. Missing translation warnings

UX 7. Когда в локали отсутствует поле.

### 5.1 Где показывать

- **A**: Inline в редакторе: на каждом translatable field placeholder «Missing in RU»
- **B**: Sidebar list «N missing translations on this page»
- **C**: На уровне сайта в health check
- **D**: Все три

**Default**: A + B. C не блокер для V1.

Response: Только A. warn значок i18n и список локалей. Добавь возможность отключать это в настройках.

### 5.2 Что считать missing

- **A**: Empty string в этой локали (но default не empty)
- **B**: Идентично default locale (не было перевода) — это тоже missing?
- **C**: Только явно отмеченное as missing

**Default**: A. B — false positive (например, имя бренда одинаковое везде).

Response: A (empty state). И то что было скопировано с другой locale и после этого не было изменено (как смотреть? там же 1 json... Фиксировать в самом json?). При этом нужно иметь возможность помечать такие поля как translated через контекстное меню (use init ui pkg context menu shadcn component). Условно если поле translatable (см мои более ранние ответы), но имеет идентиченое написание на каких то языках то нужно иметь возможность пометить его как translated чтобы warn не мозолил глаза. 

### 5.3 Поведение на public-сайте

Если RU миссит поле, а пользователь на /ru/page — что показываем?

- **A**: Empty (показывает только то что есть)
- **B**: Fallback на default locale value
- **C**: Configurable per site

**Default**: B. Лучше показать EN текст чем пусто.

Response: fallback не на en, а на default language value. Если его тоже нет то просто пусто. При этом нужно добавить возможность явно указывать fallback locale в settings. И вообще отключать fallback, тоже в settings

---

## 6. Preview per locale

UX 8. Превью каждой локали без переключения активной.

### 6.1 UI

- **A**: Side panel с iframe для каждой локали
- **B**: Tabs «EN | RU | DE» прямо в превью, переключение мгновенное
- **C**: Open in new window per locale

**Default**: B. Tabs proще, не отжирают viewport.

Response: оставим это на будущее. Пока будет только переключение content lang в top panel.

### 6.2 Состояние

Превью показывает draft или published?

- **A**: Всегда draft (последние изменения)
- **B**: Toggle «Draft / Published» в превью toolbar
- **C**: Published, draft только в редакторе

**Default**: B.

Response: use default

### 6.3 Sync scroll

Когда смотришь side-by-side несколько локалей, должны ли они скроллиться синхронно?

- **A**: Да, всегда
- **B**: Toggle
- **C**: Нет

**Default**: B (по умолчанию on).

Response: мм, а как ты в ui это представляешь? Давай просто оставим это на будущее

---

## 7. Version history per locale

UX UX 14 (Rollback per locale). Каждая локаль имеет свою историю revisions.

Response: Я тоже не ебу что там. Это ты сам можешь посмотреть. UX позволяет менять locales независимо - просто создавай разные ветки и будет тебе счастье. Более сложные интеграции оставим на будущее и делать пока не будем. Так что этот пункт полностью пропускаем

### 7.1 Текущее состояние

Photon уже хранит revisions в БД (видно по `currentHeadRevisionId`, `revisionId` в коде). Они per-locale или global?

- **Я ожидаю** что они уже per-(profile, branch, locale). Подтверди / поправь.



### 7.2 UI

- **A**: Отдельная вкладка «History» в Settings
- **B**: Sidebar в Studio с timeline
- **C**: Modal по запросу

**Default**: B. Inline-доступ важен для быстрого rollback.

### 7.3 Restore granularity

- **A**: Только page-level («restore page X to revision Y»)
- **B**: Block-level («restore только этот блок»)
- **C**: Locale-level («restore всю RU к снимку от 2 дней назад»)
- **D**: Все три

**Default**: A + C для V1. B — V2.

---

## 8. Locale comparison view

UX 10. Side-by-side вьюхи двух локалей для редактирования параллельно.

Response: side by side отложим в V1.5, в V1 пропустим, так что сейчас это не делаем

### 8.1 Layout

- **A**: Split-screen: левая половина EN, правая RU
- **B**: Stacked: блоки EN сверху, блоки RU снизу
- **C**: Diff-view: показывать только различия

**Default**: A для редактирования, C — для review mode.

### 8.2 Sync scroll / sync edit

- **A**: Прокрутка синхронная, редактирование — независимое
- **B**: Прокрутка синхронная, редактирование сразу в обе локали (mirror mode)
- **C**: Полностью независимо

**Default**: A.

### 8.3 Picker

Сколько локалей одновременно?

- **A**: Ровно 2
- **B**: 2-N (можно добавить третью колонку)
- **C**: 2 для V1, 2-N для V2

**Default**: C.

---

## 9. Better mobile locale switcher

UX 12 + Edge: 20+ languages.

### 9.1 Триггер при > N локалей

Сейчас, наверное, простой dropdown. С N+ локалей нужен поиск.

- **A**: Threshold = 8 locales — переключаемся на «search modal»
- **B**: Threshold = 5
- **C**: Search всегда видимый

**Default**: A.

Response: use default 

### 9.2 Группировка

LOCALE_SCENARIOS говорит «search + grouped by region».

- **A**: Группы European / Asian / etc — хардкодом маппинг
- **B**: Группы по первой букве (A-Z)
- **C**: Просто алфавитный список с поиском

**Default**: C. Группы по региону требуют классификации, которой у нас нет.

Response: Алфавитом и никак больше

### 9.3 Recent locales

Показывать ли «recently used» сверху?

- **A**: Да, 3 последних в localStorage
- **B**: Нет

**Default**: A.

Response: use default

---

## 10. Accept-Language detection

UX, Scenario 25.

### 10.1 Когда применяем

- **A**: На landing/корне `/` (без locale prefix) — auto-redirect на /<accepted>/
- **B**: При первом визите в session — да, потом не трогаем
- **C**: Никогда (default = ничего, всегда default locale)

**Default**: A + B. Уже бывал — не трогаем.

Response: чет не особо понял варианты - я предлагаю хранить active locale в cookies чтобы был доступ на nextjs server side. Пользователь всегда попадает в locale на которой закончил. Мб next intl уже это реализует. 

### 10.2 Persistence

- **A**: Cookie на 1 год
- **B**: localStorage
- **C**: Server-side в user profile если залогинен

**Default**: A для гостей + C для залогиненных.

Response: A - только cookie, больше ничего не надо 

### 10.3 Conflict с явным выбором

Если у юзера cookie = RU, а он жмёт DE switcher — что?

- **A**: Обновляем cookie на DE, дальше используем DE
- **B**: Cookie не трогаем, текущий выбор только session
- **C**: Спрашиваем «Remember choice?»

**Default**: A. Прозрачно.

Response: use default

---

## 11. Locale preference persistence

Open Question 1.

### 11.1 MVP scope

- **A**: localStorage только (как написано в LOCALE_SCENARIOS)
- **B**: localStorage + cookie (для SSR initial render)
- **C**: localStorage + cookie + sync с user profile при логине

**Default**: B. Без cookie SSR не сможет угадать локаль на первом запросе.

Response: определились же уже ранее с этим, делаем только cookie без local storage, возможно даже нам подойдет стандартный механихзм next intl 

---

## 12. SEO metadata per locale

UX, Scenario 32.

### 12.1 Поля

Какие SEO-поля per-locale?

- **A**: title + description
- **B**: title + description + og:image
- **C**: title + description + og:image + twitter:card + canonical
- **D**: Полный набор включая JSON-LD

**Default**: C для V1, D — V2.

Response: Все поля сразу (обычные, og, twitter, json ld и т.д.). image никак не должен реагировать на locale   

### 12.2 Хранение

- **A**: Inline в page document (`page.seo.locale.<code>`)
- **B**: Отдельная сущность `pageSeoTranslation`
- **C**: В `seo` blocks внутри document

**Default**: A. Самый прямой, не плодим сущностей.

Response: use default если он действительно подойдет. Просто seo же идет отдельным пакетом на бекенде. Там сложный механиз темплейтов, ты уверен что внесение в json нам не аукнется? К тому же как быть с шаблонными страницами? doc то живет вроде в шаблоне, а вот seo данные возможно менять отдельно для конкретной сущности. Это критично. Не урезай функционал seo даже в v1. 

### 12.3 Fallback

Если для DE нет seo title — что используем в `<title>`?

- **A**: Default locale's title
- **B**: Page name (technical)
- **C**: Site title

**Default**: A → B → C цепочка.

Response: ранее я упоминал fallback locale в settings. Используем именно ее если она включена в settings. Но наврядли это вообще когда либо будет использовано т.к. в seo пакете есть сложный механизм шаблонов который уже закладывает последовательность шаблонов global -> resource specific -> resource instance. Не упускай логику нашего пакета и не делай seo топорным.

---

## 13. hreflang tags

Open Q 10. App генерирует, photon даёт данные.

### 13.1 Что включаем

- **A**: Только active locales
- **B**: Active + draft (но draft с robots noindex)
- **C**: Все включая default x-default

**Default**: A + x-default = default locale URL.

Response: use default для public бандла - обычные пользователи должны видеть только active с default locale само собой. Важный момент - default можно сделать только active locale. у default locale нельзя сменить статус с active на другой. Для admin бандла (/photon-admin) надо отображать все locales включая draft. На draft надо вешать draft badge в top panel content locale switcher.

### 13.2 Формат URL

- **A**: Полный URL с https://domain
- **B**: Path-only `/en/page`

**Default**: A. RFC требует абсолютный.

Response: Не понял вопрос. Внутри app ссылки относительные, ссылки с бека (laravel) абсолютные (картинки, ассеты и т.д.). Логично же. 

### 13.3 Где имплементировать

- **A**: В `@init/seo` — добавить функцию `buildHreflangLinks(locales, currentPath)` 
- **B**: В demo nextjs как утилита
- **C**: В layout.tsx hardcoded

**Default**: A. Reusable.

Response: use default

---

## 14. Analytics segmentation

V1 Integrations.

### 14.1 Стек

- **A**: Google Analytics
- **B**: PostHog
- **C**: Plausible / Umami
- **D**: Не специфицируем — просто emit events с `locale` dimension

**Default**: D. Photon не выбирает analytics-провайдер, мы кладём locale в event payload.

Response: use default.

### 14.2 Какие события

- **A**: page_view + locale
- **B**: + locale_switch (когда юзер переключает)
- **C**: + interface_locale_switch (отдельно)

**Default**: A + B + C.

Response: use default

---

## 15. Performance V1

### 15.1 Message lazy-loading

Сейчас все interface messages грузятся сразу (`enMessages`, `ruMessages` из `@/src/messages/`). При 10+ локалях это весомо.

- **A**: Dynamic import per route locale: `(await import(\`../messages/\${locale}.json\`)).default`
- **B**: Bundle всё в один файл с tree-shake
- **C**: Не трогать, MVP справляется

**Default**: A. Но проверь — если уже dynamic import есть, оставляем как есть.

Response: на public бандле пользователю не должны улетать левые locales. Только его. При смене locale один фиг летит запрос на сервер - отдаем страницу на другом языке. Это тоже КРИТИЧЕСКИ важно. Для админки в принципе можно так же сделать, чтобы она не лагала.

### 15.2 Locale-specific cache

Стратегия кэша resolved pages:

- **A**: Cache key включает locale → разные locale = разные cache entries (естественно)
- **B**: Shared cache + locale в payload (риск пересечений)

**Default**: A. Уже так? Скажи.

Response: use default
