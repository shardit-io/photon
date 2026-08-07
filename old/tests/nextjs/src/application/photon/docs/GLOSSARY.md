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

## Theme Root

The DOM node that provides CSS variables for runtime UI. Admin dialogs inherit from `photon-builder-theme-root`; public dialogs inherit from `photon-public-runtime`.
