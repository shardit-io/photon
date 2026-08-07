# Photon App Factory Architecture

## Goal

Build Photon around one app-level composition root with:

- one-time config binding
- module-based IoC
- request-scoped runtime context
- clean server/client separation
- no stringly-typed route or API prefix hardcoding in feature packages

## Core Position

Do not build this around:

- passing config through every helper
- global mutable singleton config
- app packages importing app-level runtime directly
- separate unrelated server/client configs that can drift

Build it around:

- one shared static app definition
- server/client adapters on top of the same core definition
- typed extension points
- request-scoped context created by the server adapter

## Factory Shape

Prefer one root factory:

```ts
const photon = createPhotonApp({
  routes: {
    admin: {
      canonical: "/photon",
      aliases: ["/photon-admin"],
    },
    queryKeys: {
      mode: "mode",
      contentLocale: "contentLocale",
      profile: "photonProfile",
      branch: "photonBranch",
      revision: "photonRevision",
    },
  },
  api: {
    photon: "/photon/v1",
    profiles: "/photon-profiles/v1",
    uploads: "/temporary-uploads/v1",
  },
  modules: [
    authPhotonModule(),
    commercePhotonModule(),
    seoPhotonModule(),
  ],
});
```

This should return the whole app platform:

```ts
photon.config
photon.routes
photon.urls
photon.intent
photon.modules
photon.server
photon.client
photon.api
```

## Server / Client Split

Do not make two independent factories like:

- `photonServerAppFactory()`
- `photonClientAppFactory()`

That creates config drift and duplicate composition logic.

Instead:

1. Create one shared factory:

```ts
const photon = createPhotonApp(config);
```

2. Expose server/client surfaces from the returned object:

```ts
photon.server.createRequestContext(...)
photon.server.resolveAdminRoute(...)
photon.server.resolvePublicRoute(...)

photon.client.createLinkComponent(Link)
photon.client.usePublicAdminShortcut(...)
photon.client.createHostRuntime(...)
```

This gives one source of truth and two execution adapters.

## Recommended Internal Layers

### 1. Static app definition

Pure, serializable, no request state:

- route config
- API prefixes
- query keys
- locale policy
- installed modules
- normalized defaults

### 2. App platform

Built once from config:

- URL builders
- route classifiers
- intent policy
- registries
- server helpers
- client helpers
- SDK/API factories

### 3. Request context

Built per request:

- auth state
- route locale
- current path
- search params
- workspace selection
- bound URL helpers
- bound redirect helpers
- bound services

## Why One Factory Is Better

With one root factory:

- packages register once
- server/client share canonical route logic
- aliases are resolved consistently
- API prefixes remain aligned with route policy
- tests can instantiate multiple app instances safely

With two separate factories:

- module registration duplicates
- route defaults drift
- package setup order can diverge
- tests become harder to reason about

## Module IoC Model

Feature packages must not import app-level runtime from the host app.

They should export modules:

```ts
export const commercePhotonModule = createPhotonModule({
  name: "commerce",
  setup(app) {
    app.runtime.registerPageDecorator(withCommerceResources);
    app.search.registerProvider(searchCommerceCatalogItems);
    app.navigation.registerRedirectResolver("commerce", ({ ctx, input }) => {
      return ctx.urls.admin({
        path: input.path,
        mode: "builder",
        workspace: input.workspace,
      });
    });
  },
});
```

The app installs modules; modules do not reach upward into the app.

## What Packages Need

Packages do not need raw config.

Packages need capability APIs:

- `ctx.urls.admin(...)`
- `ctx.urls.public(...)`
- `ctx.intent.isAdminPath(...)`
- `ctx.query.readWorkspace(...)`
- `ctx.query.writeWorkspace(...)`
- `app.navigation.registerRedirectResolver(...)`
- `app.runtime.registerPageDecorator(...)`
- `app.search.registerProvider(...)`

This keeps route structure private to the platform.

## Request-Scoped Context

Yes, request-scoped context is the right model.

But it should be exposed as Photon runtime API, not as direct React cache usage.

Public shape:

```ts
const ctx = photon.server.createRequestContext(input);
```

or

```ts
const ctx = photon.server.getRequestContext();
```

Internal implementation may use:

- `react cache()`
- `AsyncLocalStorage`
- explicit parameter threading in tests

But packages should depend on Photon server context APIs, not on React internals.

## Context Rules

Keep request context small and stable:

```ts
type PhotonRequestContext = {
  config: PhotonResolvedConfig;
  route: {
    locale: string;
    path: string;
    searchParams: URLSearchParams;
  };
  auth: PhotonAuthState;
  workspace: PhotonWorkspaceState;
  urls: PhotonUrlHelpers;
  intent: PhotonIntentHelpers;
  services: PhotonRequestServices;
};
```

Do not turn context into an open property bag for every package.

## Extensibility Model

Do not let every package augment `PhotonRequestContext` directly.

Prefer typed registries / extension points:

- navigation redirect resolvers
- metadata resolvers
- page decorators
- search providers
- runtime resource providers

## Implementation Status

Implemented in the current workspace:

- shared neutral `createPhotonApp(...)` in `@init/photon-nextjs`
- separate `createPhotonServerApp(app)` and `createPhotonClientApp(app)` adapters
- app-level runtime split in demo/test apps:
  - `runtime/app.ts`
  - `runtime/server-app.ts`
  - `runtime/client-app.ts`
- route config binding for:
  - admin route detection
  - admin/public redirects
  - public admin shortcut
  - next link prefixing
  - search result href generation
- API prefix binding for:
  - page service
  - workspace service
  - public search handler
- navigation config injected into Photon public/studio providers so search and mode persistence use bound route/query keys
- route-layer wiring updated to call bound server adapter methods instead of raw package helpers

Important implementation detail for bundle safety:

- `runtime/app.ts` imports only the neutral `createPhotonApp`
- `runtime/server-app.ts` imports only `@init/photon-nextjs/server`
- `runtime/client-app.ts` imports only `@init/photon-nextjs/public-client`

That keeps server-only dependencies out of the client composition entrypoint while preserving one shared app definition.
- studio extensions
- account tab extensions
- site frame extensions

If type augmentation is needed, keep it limited to registry maps, not the full request context object.

## URLs and Navigation

Route knowledge must live in one place.

The platform should own:

- canonical admin path
- admin aliases
- public path rules
- query key mapping
- workspace query semantics
- route locale normalization
- redirect builders
- admin intent parsing

Examples:

```ts
photon.urls.admin({ path, locale, mode, workspace })
photon.urls.public({ path, locale, workspace })
photon.routes.isAdminPath(pathname)
photon.routes.stripAdminPrefix(pathname)
photon.routes.applyAdminPrefix(pathname)
```

Client and server should both consume these same route helpers.

## API Factories

API prefixes should be bound at app creation time as well.

Examples:

```ts
const pageService = photon.api.createPageService(apiTransport);
const workspaceService = photon.api.createWorkspaceService(apiTransport);
const searchHandler = photon.api.createSearchHandler({ api, contentLocale });
```

Services should use prefixes from resolved app config, not hardcoded strings.

## Next.js Integration

The physical route folder still belongs to the host app.

Example:

- `app/[locale]/photon/[[...path]]/page.tsx`
- `app/[locale]/[[...path]]/page.tsx`

That is acceptable.

Photon should define route semantics and builders, but Next app code still declares route entrypoints.

## Migration Strategy

### Phase 1

Introduce `createPhotonApp()` and keep old defaults internally.

### Phase 2

Refactor server/client helpers to consume bound app surfaces instead of string constants.

### Phase 3

Move packages to module registration and capability APIs.

### Phase 4

Deprecate direct helper constructors that require separate route/API config arguments.

## Final Recommendation

Preferred architecture:

- one shared `createPhotonApp(config)` factory
- one resolved app definition
- `server` and `client` adapters returned from that same app object
- request-scoped server context
- module registration through IoC
- packages using capability APIs instead of app imports or raw config

Do not split this into separate top-level server/client factories.
Split it into shared core + server/client surfaces on the returned app object.
