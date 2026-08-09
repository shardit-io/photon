# Flow registry — check here BEFORE exploring code

Every flow a past session had to work out from raw source. Reading a `mapped` row costs one file
read; re-deriving it from code has cost a single session **190k tokens**, twice, for the same flow.

Protocol: `Skill(flow-grounding)`. Writer: `Agent(subagent_type: "flow-mapper")`.
Template: [`_TEMPLATE.md`](_TEMPLATE.md). Verifier: `bash doc/traceability/check-flow-docs.sh`.

## Status values

| Status | Meaning | What you do |
|---|---|---|
| `mapped` | A doc exists **here** with verified anchors | Read it, run the verifier for its id, get on with the task |
| `inherited` | A pre-existing doc describes it, but with **no anchor block** — nothing re-checks it | Treat it as a lead, not as truth. Verify against code before acting; when you touch the area, upgrade it to `mapped` |
| `stub` | Known-expensive flow, nobody wrote it down | **Writing the doc is part of your task** |

A flow that is not listed at all: **add the row before you start investigating**, so the next agent
knows it is a known flow even if you only get partway.

**Why `inherited` exists.** `old/docs/flows/FL-00*.md` and `new/docs/flows/FL-00*.md` were written
before this layer and pin code with `file://` links and prose — the format the anchor ranking below
rates worst. They are genuinely useful and must not be deleted, but nothing detects when they go
stale, so they do not get to claim `mapped`. Upgrading one is cheap: derive it once more against
current code, fill `_TEMPLATE.md`, add the anchor block.

## Registry

| Flow id | Area | Side | Status | Doc | Contracts |
|---|---|---|---|---|---|
| `host-tenant-resolve-and-delivery` | tenancy → public delivery | new | `inherited` | [FL-002](../../new/docs/flows/FL-002-delivery-page-resolve-flow.md) | UC-001, D-001, D-002 |
| `compile-on-publish-release` | publishing | new | `inherited` | [FL-003](../../new/docs/flows/FL-003-publish-delivery-artifact-compile.md) | UC-002, D-003 |
| `command-gateway-authz-write-path` | auth / write perimeter | new | `inherited` | [FL-004](../../new/docs/flows/FL-004-command-gateway-authorization-and-dispatch.md) | UC-003 |
| `es-append-and-projection` | event sourcing | new | `inherited` | [FL-005](../../new/docs/flows/FL-005-event-sourcing-append-and-subscription-projector.md) | D-004 |
| `tenant-provisioning-and-seed` | tenancy | new | `inherited` | [FL-001](../../new/docs/flows/FL-001-tenant-provisioning-and-seed-flow.md) | UC-004 |
| `kit-block-registration-render` | extension system | new | `stub` | — | — |
| `studio-edit-draft-publish` | studio / editing UX | new | `stub` | — | — |
| `ssr-hydration-transport` | frontend data flow | new | `stub` | — | — |
| `manifest-generate-and-resolve` | page render | old | `inherited` | [FL-001](../../old/docs/flows/FL-001-manifest-generation-and-resolve.md) | UC-001 |
| `canvas-mode-switching` | editing UX | old | `inherited` | [FL-002](../../old/docs/flows/FL-002-nextjs-runtime-and-studio-rendering.md) | UC-002, UC-003, D-002 |
| `document-draft-save-and-publish` | editing UX | old | `inherited` | [FL-003](../../old/docs/flows/FL-003-document-studio-draft-save-and-publish.md) | UC-004 |
| `profile-snapshot-and-shadow-sync` | profiles | old | `inherited` | [FL-004](../../old/docs/flows/FL-004-profile-workspace-snapshot-and-shadow-sync.md) | D-003 |
| `staged-media-two-phase-upload` | media | old | `inherited` | [FL-005](../../old/docs/flows/FL-005-media-staging-and-document-association.md) | UC-005, D-005 |
| `package-dist-sync-chain` | build / dev loop | old | `stub` | — | — |

The three `new`-side `stub` rows and `package-dist-sync-chain` have no prior doc at all — they are
the flows an agent is most likely to burn a session re-deriving. `Contracts` cites the per-side ids
(`new/docs/usecases/UC-00*`, `old/docs/decisions/D-00*`); **the two sides number independently, so
always say which side you mean** — `D-001` is "aggregate boundaries" in `old/` and "multi-tenant
DB-per-tenant" in `new/`.

## Anchor rules (measured, not guessed)

Measured over ~2–3 months of a real repository's history:

| Anchor | Measured behaviour | Use |
|---|---|---|
| `file:line` | ~77% wrong after 24 days, fails silently | **never** |
| absolute path | 6–10% rot over 2 months, in correlated bursts | only alongside a symbol |
| class / symbol name | same rot rate as paths, but survives module moves that break paths | yes |
| route literal | 0 renames in 72 days (strictly additive) | strong |
| test-case name | 92% verbatim over 58 days, and breaks *exactly* when behaviour changes | **strongest** |
| `absent:` | the only anchor that catches a mechanism being replaced | mandatory |

Anchor format is line-oriented inside `<!-- flow-anchors ... -->`, `kind: needle :: path`, so every
check is a plain `grep -F` — no regex escaping, no parser, no false negatives from punctuation.

**A stale anchor is never fixed by editing the anchor.** That converts a detected lie into a hidden
one. Re-derive the flow, rewrite the doc, refresh the block, bump `verified_at`.

**Photon-specific anchor guidance.** `absent:` anchors are searched inside the source roots listed
in `ABSENT_SCOPE` in [`check-flow-docs.sh`](../traceability/check-flow-docs.sh), with build output,
`node_modules/`, `vendor/` and shipped `dist/` excluded. A dead symbol lives on for months in
`old/pkg/npm/*/dist/` and `new/kotlin/*/build/`, so those exclusions are what make an `absent:`
anchor mean anything here — never delete one to make a check pass.

**Anchoring a `new/` flow: the paths are in a different git repo.** `new/kotlin` and `new/frontend`
are gitlinks, so a symbol anchor pointing into them is verified by this script but versioned
elsewhere. That is fine — the anchor is a `grep -F` against the working tree — but it means a flow
doc can go stale from a commit that never appears in the root repo's `git log`.
