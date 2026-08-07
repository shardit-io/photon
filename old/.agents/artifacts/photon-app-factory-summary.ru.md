# Photon App Factory: что сделано

## Коротко

В Photon внедрена новая схема композиции приложения:

- один общий `createPhotonApp(...)` как source of truth
- отдельный server adapter
- отдельный client adapter
- app-level wiring в demo и `tests/nextjs` переведён на эти адаптеры
- роутинг, query keys и API prefixes больше не размазаны строками по разным helper'ам

Цель была такая:

- убрать хардкод `/photon-admin`
- перестать таскать config руками через каждый helper
- не допустить утечки серверных зависимостей в клиентский bundle
- подготовить основу для нормального IoC и расширений

## Что именно сделано

### 1. Появился общий app definition

Добавлен нейтральный app factory в `@init/photon-nextjs`:

- `createPhotonApp(...)`
- `app-config.ts`
- `app.ts`

Он хранит:

- admin route config
- query keys
- API prefixes
- нормализованные defaults

Важно: этот слой не должен тащить server-only или client-only зависимости.

### 2. Появились отдельные адаптеры

Сделаны два adapter surface:

- `createPhotonServerApp(app)`
- `createPhotonClientApp(app)`

Смысл:

- `app` остаётся общим и нейтральным
- server/client логика навешивается сверху
- конфиг задаётся один раз, а не дублируется

### 3. Разведён app layer

В demo и в `tests/nextjs` добавлены отдельные runtime entrypoint'ы:

- `runtime/app.ts`
- `runtime/server-app.ts`
- `runtime/client-app.ts`

Теперь схема такая:

- `runtime/app.ts` импортирует только `createPhotonApp`
- `runtime/server-app.ts` импортирует только server surface
- `runtime/client-app.ts` импортирует только public/client surface

Это и есть основная защита от протекания серверного кода в клиентский граф.

### 4. Route config начал реально использоваться

Через app binding теперь проходят:

- admin route redirects
- public/admin intent policy
- internal admin link prefixing
- public admin shortcut
- часть host navigation/query behavior

То есть `/photon-admin` больше не единственная жёстко вшитая модель на уровне runtime wiring.

### 5. API prefixes тоже переведены на config

Конфигурируемыми стали:

- page service endpoints
- workspace service endpoints
- public search handler endpoints

Раньше тут был разрыв:

- Laravel prefix можно было менять
- TS runtime продолжал ходить в старые хардкодные URL

Теперь этот слой выровнен.

### 6. Navigation state дотянут до Photon runtime

В `@init/photon` добавлен navigation config для runtime surface:

- `adminPathPrefix`
- `queryKeys`

Он прокинут в:

- public provider
- studio provider
- search href builder
- browser mode persistence

Это важно, потому что иначе app factory жил бы отдельно, а Photon UI продолжал бы собирать URL по старым строкам.

### 7. Tests layer обновлён

Обновлено `tests/nextjs`:

- runtime wiring
- route adapters
- контракты

Добавлены/обновлены проверки на:

- разделение local client/server entrypoint'ов
- кастомный admin prefix
- кастомный mode query key
- отсутствие зависимости public runtime от Next API search route

## Что теперь у нас есть

Сейчас у нас уже есть нормальный каркас для дальнейшей IoC-сборки:

### Есть один общий app object

Примерно такого класса:

```ts
const photonApp = createPhotonApp({
  routes: { ... },
  api: { ... },
});
```

### Есть отдельные bound surfaces

```ts
const photonServerApp = createPhotonServerApp(photonApp);
const photonClientApp = createPhotonClientApp(photonApp);
```

### Есть app-level usage вместо сырых helper'ов

Например:

- server route layer использует `photonServerApp.resolve...`
- client page layer использует `photonClientApp.create...`

### Есть более правильная граница зависимостей

Теперь архитектура явно говорит:

- shared config живёт в одном месте
- server capabilities живут только в server adapter
- client capabilities живут только в client adapter

Это намного ближе к нормальному IoC, чем предыдущая схема с набором разрозненных helper'ов и строковых констант.

## Почему так лучше

### 1. Не нужно прокидывать config в каждый helper

Это был плохой DX и плохой API.

Теперь bind делается один раз в composition root.

### 2. Нет глобального mutable singleton

Мы не пошли в модель:

```ts
setPhotonConfig(...)
```

Это было бы удобно на старте, но плохо для:

- SSR
- тестов
- нескольких app instances
- параллельных runtime сценариев

### 3. Server/client не расходятся по конфигу

Если делать две независимые фабрики, легко получить рассинхрон:

- route config один
- redirects другие
- search href третьи

Сейчас source of truth один.

### 4. Это подготовка под расширения

Пакеты-расширения не должны импортировать app-level runtime напрямую.

С текущей схемой уже можно строить следующий слой:

- app factory как composition root
- modules/registries поверх него
- capability API вместо доступа к строкам и path'ам

## Что ещё осталось сделать

Ниже не баги в текущем изменении, а следующий слой работ.

### 1. Довести модульную IoC-регистрацию

Пока появился хороший app foundation, но ещё не сделан полный module contract вида:

```ts
createPhotonModule({
  setup(app) { ... }
})
```

Это следующий логичный шаг.

### 2. Собрать typed registries для расширений

Нужны стабильные extension points:

- redirect resolvers
- page decorators
- metadata resolvers
- search providers
- runtime resource providers

Сейчас база для этого уже появилась, но сами registries ещё не оформлены как полноценный public contract.

### 3. Доделать request-scoped server context как first-class API

Мы обсудили правильную модель:

- request-scoped context должен быть
- но не как публичный `react cache()`

Это ещё стоит собрать как отдельный clean contract:

- `createRequestContext(...)`
- `getRequestContext()`
- bound services / urls / intent

### 4. Дочистить оставшиеся старые defaults и вспомогательные слои

Сейчас default значения уже централизованы лучше, но местами ещё остаются fallback-модели на уровне helper'ов и host/runtime-кода.

Их стоит постепенно приводить к одной схеме:

- всё через app config
- всё через bound surfaces
- минимум локальных строковых fallback'ов

### 5. Подготовить public module API для пакетов-расширений

Следующая большая задача:

- чтобы `commerce`, `settings`, `seo` и прочие пакеты не думали про app path напрямую
- а получали capability API из платформы

То есть не:

- “знаю, что admin route = `/photon-admin`”

а:

- “строю admin href через platform navigation service”

## Практический итог

На текущем этапе Photon переведён с модели:

- много helper'ов
- строковый хардкод
- слабая DI-граница

на модель:

- один shared app definition
- отдельные server/client adapters
- bound config
- подготовленная основа под IoC и расширяемость

Это уже не локальный патч под rename route. Это нормальный каркас, на который можно дальше ставить module system и request-scoped platform context.
