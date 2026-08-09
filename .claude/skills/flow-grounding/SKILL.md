---
name: flow-grounding
description: "MANDATORY before exploring code to understand how an existing feature/flow works, and before spawning any Explore/research subagent at a flow. The lookup-first-then-write-back protocol: check doc/flows/INDEX.md, verify the doc's anchors, and if the flow is unmapped or stale, investigate ONCE and write the answer back as a flow doc so no future session re-derives it. Activates on: \"how does X work\", \"where is X implemented\", \"find the X flow\", \"trace the X\", \"map the X\", debugging an unfamiliar feature, onboarding to a subsystem, \"как работает\", \"где находится\", \"найди flow\", \"разберись как устроено\". If you are about to grep the codebase to learn how something works, read this first."
---

# Flow grounding — look it up, then write it back

An agent once spawned two Explore subagents to re-derive one product's core creation flow:
**109.9k + 80.1k tokens, then the answer was thrown away.** That flow had been re-derived before,
and would have been again. This skill is the loop that stops that.

## The protocol

### 1. Look it up first

Read [`doc/flows/INDEX.md`](../../../doc/flows/INDEX.md). It lists every flow a past session has
already had to work out.

- **Row says `mapped`** → read that doc. It has the ordered call chain, the decision points, the
  extension points, and the known wrong turns. Go to step 2.
- **Row says `stub`** → the flow is known to be expensive but nobody has written it down.
  You are the one who writes it. Go to step 3.
- **Not listed** → add the row *before* you start investigating, so the next agent knows it is a
  known flow even if you only get partway. Then go to step 3.

Do not skip this because the task "looks small". The cost of checking is one file read; the cost
of skipping is the 190k-token session above.

### 2. Trust it only as far as its anchors

A flow doc ends in a `<!-- flow-anchors -->` block. Before relying on it:

```sh
bash doc/traceability/check-flow-docs.sh <flow-id>
```

- **Exit 0** → the doc's claims still pin real code. Use it, and get on with the actual task.
- **Exit 1** → the doc is stale. **Do not patch the anchor to silence it.** Go to step 3 and
  re-derive the affected part; then rewrite the doc, refresh the anchors, bump `verified_at`.

If the doc is silent on what you need — it answers the flow but not your specific question —
answer your question from code, then *add* that to the doc while you are there.

### 3. Investigate once, and make the doc the deliverable

This is the part that usually gets skipped, so make it structural rather than optional:

**When you delegate the investigation, ask for the filled template, not for prose.** Give the
subagent [`doc/flows/_TEMPLATE.md`](../../../doc/flows/_TEMPLATE.md) and require it to return the
completed doc. The `flow-mapper` subagent type exists for exactly this
(`Agent(subagent_type: "flow-mapper")`) and already carries these rules.

A research subagent that returns prose has produced something you will throw away. The same
tokens, spent returning a filled template, produce a durable artifact. There is no trade-off
here — only a choice of output format.

Then: write the file, run the verifier, update the INDEX row to `mapped`.

## What makes a flow doc worth reading

**The ordered call chain is the whole point.** An architecture map and a usecase already give you
an unordered *set* of participating classes; reconstructing the *ordering* is what costs the
tokens. If your doc lists participants without edges, you have written a worse architecture map.

**Cite symbols, never `file:line`.** Measured over a real repo's history: `file:line` citations
are ~77% wrong after 24 days and fail *silently* — the file still exists, the line just means
something else now. Symbols survive module moves that break paths.

Bad:
```
The collision check is at ProvisionVendorAction.php:320.
```

Good:
```
`tenantDomainExists` — `.../Actions/Internal/ProvisionVendorAction.php` — called by
`allocateTenantDomain`, which appends a `-v{attempt}` suffix rather than failing.
```

**Record the wrong turns.** A doc that is merely incomplete costs a grep. A doc that is
confidently wrong costs a session. Real example: an architecture map stated that
`ResolveTenantDomainAvailabilityAction` owns domain-collision checks. The file exists, so the
claim survives every existence check — but it belongs to the tenant *rename* flow, not
provisioning. An agent sent there debugs the wrong bounded context. If you find such a trap,
the "Gotchas" section is where it goes.

## Anchor kinds and how well they hold

Measured over ~2–3 months of a real repo's history, not guessed:

| Anchor | Measured behaviour | Use |
|---|---|---|
| `file:line` | ~77% wrong after 24 days, fails silently | **never** |
| absolute path | 6–10% rot over 2 months, in correlated bursts | only alongside a symbol |
| class / symbol name | same rot rate as paths, but survives module moves that break paths | yes |
| route literal | 0 renames in 72 days (strictly additive) | strong |
| test-case name | 92% verbatim over 58 days, and breaks *exactly* when behaviour changes | **strongest** |
| `absent:` | the only anchor that catches a mechanism being **replaced** | mandatory |

`absent:` deserves a word because it is the one people skip. It is the only anchor that catches a
mechanism being *replaced*, and that is not theoretical: one system's manifest mechanism changed
from `CoreModulePlugin` / `ManifestAddon` to `AddonCatalogRegistry`, and the docs kept describing
the dead one for months because every existence check still passed. `absent: CoreModulePlugin`
would have caught it the next time anyone ran the verifier.

Pin every prose claim that could go false to a `behaviour:` anchor — a test whose name asserts it.
A claim with no test behind it is an unanchored claim; if you cannot anchor it, say so in the doc
rather than leaving it looking verified.

## Boundaries

- Flow docs are **descriptive** — how it is wired today. They never outrank
  [`doc/invariants/*`](../../../doc/invariants) or [`doc/usecases/*`](../../../doc/usecases). If a
  flow doc disagrees with a contract, the contract wins and the *code* is the bug — unless the
  contract was deliberately superseded, in which case surface that instead of silently rewriting.
- Do not duplicate the contracts into the flow doc. Link them, and describe only the wiring.
- Do not duplicate the architecture map's extension-point table. Link the row you rely on.
- Per-flow docs live under `doc/flows/<area>/<flow-id>.md`.

## Related

- `Skill(engineering-rules)` — the binding contract for *changing* code, once you understand it.
- [`doc/SOURCE_OF_TRUTH.md`](../../../doc/SOURCE_OF_TRUTH.md) — precedence and artifact classes.
