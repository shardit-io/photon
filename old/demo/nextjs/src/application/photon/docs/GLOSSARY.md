# Photon Glossary

## Public Runtime

The live website rendering surface. It serves public pages, storefront interactions, localized navigation, and public search. Its initial client graph must not statically import admin/editor/studio modules.

## Admin Runtime

The `/photon-admin` workspace surface. It owns editing, profile/branch management, preview controls, and admin search links.

## Runtime Surface

The current target for shared Photon UI. Public surface links must resolve to public routes; admin surface links must resolve to `/photon-admin` routes.

## Interaction Surface

A package-registered non-inline UI surface such as an auth dialog, site search dialog, panel, or toast message family. Packages own definitions and renderers; hosts only compose modules and renderer adapters.

## Interaction Action

A package-registered executable interaction such as sign-in, site search, or a user-facing toast. Actions are the builder-facing concept; a v1 action may be backed by an interaction surface, a toast template, or a normal link.

## Action Instance

The site-owned editable configuration for an action definition. Instances live in `site.settings.interactions.actionInstances` and allow the same action type to be reused with different copy or presentation.

## Trigger Slot

A package-owned declaration that a block or shell component exposes a clickable interaction point. Example: the header can expose `search` and `auth` trigger slots without core interpreting auth/search-specific behavior.

## Trigger Binding

The site-owned mapping from a trigger slot to an action instance and optional overrides or guards. Bindings live in `site.settings.interactions.triggerBindings`.

## Interaction Guard

A package-registered condition that may block a trigger and require an action before continuing. Example: `auth.required` can request the configured sign-in action before checkout or publishing.

## Guard Evaluator

The package-owned runtime function for an interaction guard. Core resolves the generic trigger pipeline and calls evaluators by guard definition id; packages such as auth decide whether a guard is allowed or blocked.

## Missing Evaluator Policy

The guard-definition policy used when a trigger references a guard but no package evaluator is registered. Explicit guards fail closed by default; `allow` must be set deliberately by the package that owns the guard.

## Interaction Execution

The generic runtime pipeline that resolves a trigger slot binding, evaluates guard instances, executes the guard action when blocked, and otherwise executes the main action. Core owns this pipeline but not feature-specific auth/search state.

## Interaction Execution Result

The structured result returned by action and trigger execution. It reports whether anything executed and why, using statuses such as `executed`, `blocked`, `missing-action`, `missing-evaluator`, `missing-renderer`, and `fallback`.

## Surface Definition

The package-owned interaction surface contract. It declares the surface id, kind, renderer key, editable fields, default instances, default intent bindings, and default toast templates.

## Surface Instance

The site-owned editable configuration for a surface definition. Instances live in `site.settings.interactionSurfaces.instances` and can provide different copy or variants for the same package surface.

## Surface Trigger

The runtime action value used by buttons or package actions to open a surface. A trigger targets an intent or a concrete surface instance and may provide per-trigger overrides.

## Intent Binding

The site-level mapping from semantic action intent to a surface instance, stored in `site.settings.interactionSurfaces.intents`. Example: `auth:sign-in` can point to the default auth dialog while another intent points to a publish-specific auth dialog.

## Toast Template

An editable notification template stored in `site.settings.interactionSurfaces.toastTemplates` and dispatched through the existing sonner path.

## Component Library Item

A site-owned reusable block tree stored in `site.settings.componentLibrary.items`. References render the shared source; copies clone it and are independent.

## Component Reference

The runtime-safe core block `photon.component-reference`. It points to a component library item, remaps source block ids per placement, and blocks cycles/max-depth recursion.

## Component Library Usage

The usage graph for reusable component sources. Current document and site-frame usages are resolved locally; workspace-wide usages may be supplied by an optional studio host provider.

## Component Library Source Selection

The typed builder selection for editing a library source block. Synthetic block ids may still be used internally for field editors, but external contracts should know whether the editor is focused on a document block or a component-library source block.

## App API Client

The app-owned axios instance configured in `src/application/api`. It owns backend base URL, auth token propagation, visitor session headers, locale headers, and any consumer-specific transport policy. Photon packages receive this client through their service factories and must not create or own a concrete backend proxy.

## Versioned-State Module

A package-owned declaration of history labels, permissions, capabilities, commands, and diff renderers for one aggregate type. Core Photon collects these modules generically; concrete domains such as publication register their own semantics.

## Document History

Per-document or per-aggregate history loaded from Laravel versioned-state endpoints. It is separate from workspace profile history and is the editor-facing timeline for previewing, comparing, and restoring a specific document.

## Workspace History

Profile/workspace-level history for the whole site. It remains an admin recovery tool and must not be used as a substitute for document history.

## Studio Lens

The explicit read mode for Studio content: `current`, `draft`, `local-draft`, `release`, `revision`, or `time`. Revision, time, and release preview lenses are read-only and must block edit/save mutations.

## Local Draft

Browser-local IndexedDB recovery state created by Photon Studio. It is not persisted as a backend aggregate draft and must not be labelled as a server draft.

## Server Draft

A backend-owned draft for an aggregate, exposed only when the module and transport report server draft capability. It has optimistic-concurrency and stale-draft semantics distinct from local draft recovery.

## Versioned-State Transport

The app-injected service used by `@init/photon-nextjs/versioned-state` to call Laravel/package-owned history, preview, restore, release, operation, stale-draft, and command endpoints. The transport is owned by the app composition and is not a generic Next.js command proxy.

## Presence Target

The typed Studio awareness target for another editor, such as a block, field, page setting, site setting, or custom location. It is sent through the existing Laravel HTTP heartbeat and preserves legacy `editingTarget` text for compatibility.

## Presence Cursor

The timestamped awareness cursor attached to a presence target. In this Studio it means remote editor focus/selection awareness, not a pixel-perfect free mouse cursor.

## Theme Root

The DOM node that provides CSS variables for runtime UI. Admin dialogs inherit from `photon-builder-theme-root`; public dialogs inherit from `photon-public-runtime`.

## Site-Frame Slot

A named extension point inside the site-frame surface (header utility row, header navigation, header prominent area, header actions, footer navigation columns, footer legal strip, mobile bottom bar). Declared via `definePhotonSlot({ id, placement, description })`. Slots are open-registry: the photon core declares 7 standard slots, kits may declare more. Contribution registration into an undeclared slot fails composition with `PhotonUnknownSlotError`.

## Site-Frame Contribution

A capability registered by a package into a slot via `definePhotonSiteFrameContribution({ id, packageName, slot, defaults, configurable, isAvailable, component })`. The package owns id (namespaced as `<package>.<feature>`), default values, the inspector schema (`configurable`), the runtime availability predicate, and the render component. The host owns composition, override resolution, ordering, and render dispatch.

## Contribution Override

A per-profile patch on a contribution: `{ contributionId, scope, packageName, enabled?, order?, label?, ... }`. Stored under `siteSettings.contributionOverrides` as cascadable items (each override is `PhotonCascadable`). Resolved by reusing `helpers/override-resolution.ts`'s scope ladder (`package-default → site → … → workspace-draft → user-session`), so multiple overrides at different scopes layer per-field.

## Resolved Contribution

The render-time merge of a contribution's `defaults` plus all winning override layers, plus the underlying contribution object (for `component` access). Produced by `resolvePhotonSlot(slotId, registry, overrides, context)` and consumed via `useResolvedSlot(slot, registry, overrides, context)` or `usePhotonResolvedSlot(slot)` (which auto-pulls registry/overrides/context from PhotonProvider).

## Contribution-List Field

Inspector field kind `"contribution-list"` with a `slotId` field-config. Lists every contribution registered into the slot, with toggle visibility, up/down ordering controls, per-contribution reset, and an "Removed by package update" orphan section. Edits are written as `scope: "workspace-draft"` overrides into the bound `siteSettings.contributionOverrides` array.
