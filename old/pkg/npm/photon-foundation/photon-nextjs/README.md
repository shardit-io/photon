# @init/photon-nextjs

Next.js adapter and SDK for wiring @init/photon into production apps.

## Versioned-State Studio

The `@init/photon-nextjs/versioned-state` subpath exports generic Studio
versioned-state APIs:

- `createPhotonVersionedStateStudioModule`
- `createLaravelPhotonVersionedStateTransport`
- URL lens helpers and schemas
- document history/release hooks
- generic Document Bar, History Panel, Compare View, Conflict Dialog, Stale
  Draft Banner, Release Bar/Panel, Time Travel Bar, and Operations Panel

The subpath is package-agnostic. It accepts versioned-state modules collected
from `@init/photon` kits and an app-owned transport injected through
`photonApp.services.versionedState`. It must not import publication, commerce,
auth, or other concrete feature packages, and it must not introduce a generic
Next.js command proxy route.

## Назначение

@init/photon-nextjs — npm/TypeScript package; Photon integration or runtime layer. Пакет экспортирует TypeScript/React primitives для frontend-части Init/Rx и не должен смешивать backend-интеграции с клиентским runtime.

- Этот пакет находится в слое Photon. Доменная логика должна оставаться в базовых пакетах, а здесь должны быть только адаптеры, настройки страниц, runtime-провайдеры или UI-kit для конструктора.

## Установка

~~~bash
npm install @init/photon-nextjs
~~~

Проверьте peer dependencies в host-приложении, особенно версии React, Next.js и соседних <code>@init/*</code> пакетов.

## Экспорты

- <code>.</code>
- <code>./client</code>
- <code>./versioned-state</code>
- <code>./server</code>

Основные entry points:
- <code>client.tsx</code>
- <code>host/client.tsx</code>
- <code>host/index.ts</code>
- <code>index.ts</code>
- <code>server.ts</code>
- <code>versioned-state.ts</code>

## Состав пакета

- **api**: <code>api/schemas/photon.schema.ts</code>, <code>api/photon-workspace.models.ts</code>, <code>api/photon-workspace.schemas.ts</code>, <code>api/photon-workspace.service.ts</code>, <code>api/photon-workspace.transformers.ts</code>, <code>api/photon-workspace.types.ts</code>, <code>api/photon.service.ts</code>
- **components**: <code>components/use-photon-workspace-actions.ts</code>, <code>components/photon-page.tsx</code>, <code>components/photon-studio-surface.tsx</code>, <code>components/photon-workspace-chrome.tsx</code>, <code>components/photon-workspace-content.tsx</code>, <code>components/workspace-panel/workspace-create-profile-form.tsx</code>, <code>components/workspace-panel/workspace-merge-section.tsx</code>, <code>components/workspace-panel/workspace-panel-frame.tsx</code>, ...и еще 4
- **helpers**: <code>helpers/default-profile-tree.ts</code>, <code>helpers/page-helpers.ts</code>, <code>helpers/workspace-query.ts</code>
- **host**: <code>host/client.tsx</code>, <code>host/helpers.test.ts</code>, <code>host/helpers.tsx</code>, <code>host/index.ts</code>, <code>host/page.tsx</code>, <code>host/shortcuts.ts</code>, <code>host/types.ts</code>, <code>host/workspace-panel-layout.ts</code>, ...и еще 2
- **Root**: <code>client.tsx</code>, <code>constants.ts</code>, <code>index.ts</code>, <code>sdk-types.ts</code>, <code>server.ts</code>
- **server**: <code>server/build-photon-page-metadata.ts</code>, <code>server/resolve-photon-route.ts</code>, <code>server/photon-request-context.ts</code>

## Зависимости

Runtime dependencies:
- <code>lucide-react ^0.556.0</code>
- <code>sonner ^2.0.7</code>
- <code>zod ^4.1.13</code>

Peer dependencies:
- <code>@init/seo ^0.1.0</code>
- <code>@init/photon ^0.1.0</code>
- <code>@init/photon-base-kit ^0.1.0</code>
- <code>next ^16.0.0</code>
- <code>react ^19.0.0</code>
- <code>react-dom ^19.0.0</code>

## Сборка

- <code>build: tsup src/index.ts src/app.ts src/app-config.ts src/client.tsx src/public-client.tsx src/demo.ts src/host-helpers.ts src/app-router-state.ts src/versioned-state.ts src/server.ts --format esm --dts --clean --external next-intl/server</code>
- <code>prepack: npm run build</code>

## Разработка

- держите типы публичного API рядом с основными entry points;
- не добавляйте host-specific код в базовые frontend SDK;
- Photon UI-kit и adapter packages должны оставаться над <code>@init/photon</code>, не наоборот;
- перед публикацией выполните <code>npm run build</code>, если пакет собирается в <code>dist</code>.
