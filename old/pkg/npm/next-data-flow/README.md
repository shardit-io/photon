# @init/next-data-flow

Request-aware SSR data flow для Next.js пакетов, где данные с сервера сразу гидратятся в Zustand stores.

Пакет решает типовую проблему package-first Next.js приложений:

1. На серверном запросе нужно загрузить user/session/runtime данные.
2. Первый HTML render уже должен содержать эти данные.
3. Клиентские компоненты не должны напрямую читать рыхлый объект вроде `resources`.
4. Runtime state должен жить в Zustand stores, чтобы компоненты могли подписываться через selectors и не ловить лишние rerender.

`@init/next-data-flow` дает небольшой SDK для такой схемы:

```txt
Next.js server request
  -> typed server resource loaders
  -> optional React cache() dedupe
  -> serializable snapshot
  -> NextDataFlowProvider
  -> hydrated Zustand stores
  -> package/domain hooks with selector + equalityFn support
```

Пакет специально не привязан к Photon. Один и тот же data-flow слой могут использовать Photon, Commerce, Auth, Publication, Settings и будущие пакеты.

## Установка

```json
{
  "dependencies": {
    "@init/next-data-flow": "^0.1.0",
    "zustand": "^5.0.0"
  }
}
```

Для локальной разработки пакетов в этом репозитории обычно используются file dependencies:

```json
{
  "dependencies": {
    "@init/next-data-flow": "file:../../next-data-flow"
  }
}
```

## Базовая Модель

### Resource Key

Resource key - это typed id, который связывает server snapshot loader и client store hydration.

```ts
import { createNextDataResourceKey } from "@init/next-data-flow";

export const userResourceKey = createNextDataResourceKey<
  UserStoreState,
  UserSnapshot
>("auth.user");
```

Первый generic - состояние клиентского Zustand store. Второй generic - форма server snapshot.

Для простых ресурсов store state и snapshot могут быть одним типом:

```ts
export const featureFlagsKey =
  createNextDataResourceKey<FeatureFlags>("app.featureFlags");
```

### Server Resource

Server resource описывает, как загрузить одно snapshot значение во время SSR.

```ts
import {
  defineNextDataServerResource,
  cacheNextDataLoader,
} from "@init/next-data-flow/server";
import { userResourceKey } from "./keys";

const getCurrentUser = cacheNextDataLoader(async (ctx: RequestContext) => {
  return ctx.auth.getCurrentUser();
});

export const userServerResource = defineNextDataServerResource({
  key: userResourceKey,
  shouldLoad: (ctx: RequestContext) => ctx.needsAuth,
  load: (ctx: RequestContext) => getCurrentUser(ctx),
  onError: () => null,
});
```

`shouldLoad` опционален. Используйте его, чтобы не грузить ресурсы, которые не нужны текущему route/page.

`onError` опционален. Без него ошибка loader выбрасывается наружу и может завалить render. С ним ресурс может вернуть fallback или `undefined`. Если вернуть `undefined`, ключ не попадет в snapshot.

### Snapshot

Snapshot - сериализуемый объект, где ключи соответствуют resource id.

```ts
import { createNextDataSnapshot } from "@init/next-data-flow/server";

const snapshot = await createNextDataSnapshot({
  context,
  resources: [
    userServerResource,
    cartServerResource,
    featureFlagsServerResource,
  ],
});
```

Пример результата:

```ts
{
  "auth.user": { id: "1", email: "admin@example.com" },
  "commerce.cart": { id: "cart_1", items: [] }
}
```

Snapshot рассчитан на передачу из Server Component в Client Component provider.

### Store Definition

Store definition описывает, как resource snapshot превращается в Zustand store.

```ts
import { defineNextDataStore } from "@init/next-data-flow";
import { createStore } from "zustand/vanilla";
import { userResourceKey } from "./keys";

export type UserStoreState = {
  user: User | null;
  status: "idle" | "ready" | "error";
  setUser: (user: User | null) => void;
};

export const userStoreDefinition = defineNextDataStore<
  UserStoreState,
  User | null
>({
  key: userResourceKey,
  createStore: (snapshot) =>
    createStore<UserStoreState>()((set) => ({
      user: snapshot ?? null,
      status: snapshot ? "ready" : "idle",
      setUser: (user) =>
        set({
          user,
          status: user ? "ready" : "idle",
        }),
    })),
  hydrate: (store, snapshot) => {
    store.setState({
      user: snapshot ?? null,
      status: snapshot ? "ready" : "idle",
    });
  },
});
```

`createStore` выполняется один раз за lifetime provider.

`hydrate` выполняется, когда provider получает новый snapshot для уже существующего store. Это важно для client-side route transitions, переключения workspace/page в Photon и других сценариев, где server snapshot меняется без полного remount provider.

### Store Hook

Авторы domain package обычно экспортируют hook, созданный из resource key.

```ts
import { createNextDataStoreHook } from "@init/next-data-flow/client";
import { userResourceKey } from "./keys";

export const useUserStore = createNextDataStoreHook(userResourceKey);
```

Потребители используют обычные Zustand selectors:

```ts
import { shallow } from "zustand/shallow";
import { useUserStore } from "@init/auth/client";

const { name, email } = useUserStore(
  (state) => ({
    name: state.user?.name,
    email: state.user?.email,
  }),
  shallow,
);
```

Это главная идея пакета: SSR data не просто доступна на клиенте, а кладется в Zustand store с selector-level subscriptions.

## Использование Provider

Client boundary на уровне приложения регистрирует stores и получает server snapshot.

```tsx
"use client";

import { NextDataFlowProvider } from "@init/next-data-flow/client";
import { userStoreDefinition } from "@init/auth/client";
import { commerceCartStoreDefinition } from "@init/commerce/client";

const stores = [userStoreDefinition, commerceCartStoreDefinition] as const;

export function AppRuntimeProvider({
  snapshot,
  children,
}: {
  snapshot: Record<string, unknown>;
  children: React.ReactNode;
}) {
  return (
    <NextDataFlowProvider snapshot={snapshot} stores={stores}>
      {children}
    </NextDataFlowProvider>
  );
}
```

После этого любой descendant может использовать domain store hook:

```tsx
const itemCount = useCommerceCartStore((state) => state.cart?.items_quantity ?? 0);
```

## Полный Пример

Ниже минимальная реализация commerce cart resource.

### 1. Описать resource key

```ts
// @init/commerce/src/resources.ts
import { createNextDataResourceKey } from "@init/next-data-flow";
import type { CommerceCart } from "./types";

export const commerceCartResourceId = "commerce.cart";

export const commerceCartSnapshotKey =
  createNextDataResourceKey<CommerceCart | null>(commerceCartResourceId);
```

Если client store state богаче, чем snapshot, store key лучше определить в client module:

```ts
// @init/commerce/src/client.ts
import { createNextDataResourceKey } from "@init/next-data-flow";
import { commerceCartResourceId } from "./resources";
import type { CommerceCart } from "./types";

export type CommerceCartStoreState = {
  cart: CommerceCart | null;
  status: "idle" | "loading" | "ready" | "saving" | "error";
  setCart: (cart: CommerceCart | null) => void;
};

export const commerceCartResourceKey = createNextDataResourceKey<
  CommerceCartStoreState,
  CommerceCart | null
>(commerceCartResourceId);
```

Отдельный server-safe snapshot key нужен, когда server module не должен импортировать client-only store state.

### 2. Описать client store

```ts
"use client";

import { defineNextDataStore } from "@init/next-data-flow";
import { createNextDataStoreHook } from "@init/next-data-flow/client";
import { createStore } from "zustand/vanilla";
import { commerceCartResourceKey } from "./client";

export const commerceCartStoreDefinition = defineNextDataStore<
  CommerceCartStoreState,
  CommerceCart | null
>({
  key: commerceCartResourceKey,
  createStore: (initialCart) =>
    createStore<CommerceCartStoreState>()((set) => ({
      cart: initialCart ?? null,
      status: initialCart ? "ready" : "idle",
      setCart: (cart) =>
        set({
          cart,
          status: cart ? "ready" : "idle",
        }),
    })),
  hydrate: (store, initialCart) => {
    store.setState({
      cart: initialCart ?? null,
      status: initialCart ? "ready" : "idle",
    });
  },
});

export const useCommerceCartStore =
  createNextDataStoreHook(commerceCartResourceKey);
```

### 3. Описать server loader

```ts
import {
  createNextDataSnapshot,
  defineNextDataServerResource,
} from "@init/next-data-flow/server";
import { commerceCartSnapshotKey } from "@init/commerce";

const commerceCartServerResource = defineNextDataServerResource({
  key: commerceCartSnapshotKey,
  shouldLoad: (ctx: PageContext) =>
    ctx.hasBlock("commerce-cart-summary") ||
    ctx.hasHeaderExtension("commerce.cart"),
  load: async (ctx: PageContext) => {
    const response = await ctx.commerce.getCurrentCart();
    return response.data;
  },
  onError: () => null,
});

export async function resolvePageData(ctx: PageContext) {
  return createNextDataSnapshot({
    context: ctx,
    resources: [commerceCartServerResource],
  });
}
```

### 4. Гидратировать client tree

```tsx
<NextDataFlowProvider
  snapshot={snapshot}
  stores={[commerceCartStoreDefinition]}
>
  <Page />
</NextDataFlowProvider>
```

### 5. Читать через selectors

```tsx
import { shallow } from "zustand/shallow";
import { useCommerceCartStore } from "@init/commerce/client";

const { itemCount, total } = useCommerceCartStore(
  (state) => ({
    itemCount: state.cart?.items_quantity ?? 0,
    total: state.cart?.total_amount ?? 0,
  }),
  shallow,
);
```

Rerender получают только те компоненты, у которых изменились выбранные selector значения.

## Request-Aware Clients

Пакет не создает HTTP clients. Приложение должно само создавать request-aware clients в server layer и передавать их через loader context.

Хороший вариант:

```ts
type PageContext = {
  headers: Headers;
  cookies: ReadonlyRequestCookies;
  commerce: CommerceClient;
};
```

Не используйте global mutable API clients для user-specific данных: cart, auth session, favorites, account data. Server loaders должны получать те же request cookies/headers, что и page render. Иначе header может отрендерить одну корзину, а checkout - другую.

## React cache()

`cacheNextDataLoader` - прямой alias для React `cache`.

Используйте его для dedupe server calls внутри одного render/request:

```ts
const getCurrentCart = cacheNextDataLoader(async (ctx: PageContext) => {
  return ctx.commerce.getCurrentCart();
});
```

Не воспринимайте его как cross-user cache. Это dedupe внутри request/render, а не долговременное кеширование.

## Обработка Ошибок

По умолчанию ошибки loader выбрасываются наружу:

```ts
defineNextDataServerResource({
  key,
  load: async () => criticalData(),
});
```

Для optional resources используйте `onError`:

```ts
defineNextDataServerResource({
  key,
  load: async () => optionalData(),
  onError: () => null,
});
```

Если вернуть `undefined`, ключ не попадет в snapshot:

```ts
onError: () => undefined;
```

## Правила Store Hydration

`NextDataFlowProvider` создает stores один раз и держит их стабильными через `useRef`.

При первом render:

```txt
snapshot -> createStore(snapshotValue)
```

При последующих изменениях snapshot:

```txt
snapshot -> definition.hydrate(existingStore, snapshotValue)
```

Если definition не содержит `hydrate`, существующее состояние store не меняется при обновлении snapshot.

Так автор пакета сам решает, что делать при смене route/page: заменить state, merge state или игнорировать новый server snapshot.

## Рекомендуемая Структура Пакета

Для domain package:

```txt
src/
  resources.ts  server-safe resource keys and ids
  client.ts     "use client" store definitions and hooks
  server.ts     server resource loaders, optional
  index.ts      server-safe exports
```

Client-only exports лучше держать за `./client` export:

```json
{
  "exports": {
    ".": "./src/index.ts",
    "./client": "./src/client.ts",
    "./server": "./src/server.ts"
  }
}
```

Так меньше риск случайно импортировать client hooks в server-only modules.

## Паттерн Интеграции С Photon

Photon может использовать `@init/next-data-flow` как runtime data layer:

```txt
builder resolves page/document/site
  -> extensions inspect page composition
  -> server resource loaders run for required packages
  -> snapshot is passed into NextDataFlowProvider
  -> builder blocks use package hooks
```

Blocks должны предпочитать domain hooks:

```ts
const cart = useCommerceCartStore((state) => state.cart);
```

Вместо прямого чтения transport data:

```ts
const { resources } = usePhoton();
const cart = resources.commerceCartSummary;
```

Сырые builder resources могут остаться как legacy/transport слой, но переиспользуемые package components должны работать через typed stores.

## Текущие Ограничения

- В пакете пока нет global resource registry. Сейчас apps явно передают массивы resources и stores.
- Пакет не диктует, как создавать request-aware API clients.
- Snapshot на boundary provider структурно имеет тип `Record<string, unknown>`. Type safety обеспечивается на уровне keys, loaders и store definitions.
- Store cleanup привязан к lifetime provider. Если приложению нужен per-route disposal, создайте provider boundary на уровне route/runtime surface.
- Loaders выполняются параллельно через `Promise.all`. Если ресурсы зависят друг от друга, опишите зависимость внутри loader или разбейте snapshot creation flow.

## Цели Дизайна

- SSR-first доступность данных.
- Zustand-first client runtime state.
- Поддержка selector + equalityFn без wrapper hacks.
- Package-level ownership для stores и loaders.
- Request-aware data loading.
- Минимум предположений о приложении, кроме React и Next.js server/client boundaries.
- Server-safe и client-safe exports.

