# Which source wins, and how to treat each kind of artifact

Read this when documents disagree about how the system *should* behave, when you are deciding
whether a file is a live contract, or after editing governance docs.

Where each kind of document lives, and when to open it, is a separate question answered by
[`INDEX.md`](INDEX.md). This file answers only *who wins* and *what may I trust*.

## Precedence when sources disagree

1. Platform & developer instructions
2. Business intent — [`old/demo/PHOTON_BUSINESS.md`](../old/demo/PHOTON_BUSINESS.md) — then the
   decision ledgers: root [`decisions/`](decisions/INDEX.md), then the per-side ones
   ([`new/docs/decisions/`](../new/docs/decisions/Index.md),
   [`old/docs/decisions/`](../old/docs/decisions/Index.md)) for work on that side
3. [`invariants/`](invariants/) — non-negotiable system laws & boundaries. For `new/`, the
   47-item non-regression contract in
   [`new/kotlin/docs/architecture/V2_BUILD_BLUEPRINT.md`](../new/kotlin/docs/architecture/V2_BUILD_BLUEPRINT.md)
   sits at this rung, and so does
   [`STACK.md`](../new/kotlin/docs/architecture/STACK.md) for stack questions
4. Usecases — desired end-to-end behaviour: [`new/docs/usecases/`](../new/docs/usecases/),
   [`old/docs/usecases/`](../old/docs/usecases/)
5. Descriptive: [`flows/INDEX.md`](flows/INDEX.md) and the flow docs it lists,
   [`new/kotlin/docs/reference/`](../new/kotlin/docs/reference/), `old/docs/{cookbook,runbook}/`,
   `new/RUN.md`, `old/CLAUDE.md` — how it is wired **today** (see the caveat below)
6. Bounded-context glossaries and READMEs (helper context)
7. Code and tests — enforcement *evidence*, not the spec

When sources contradict, say so explicitly in your report and choose the most reliable one by
freshness and context.

**`new/` outranks `old/` only for `new/`.** They are two implementations of one product, not two
versions of one truth. A `new/` decision does not overturn an `old/` one, and vice versa; the
product-level intent both answer to is the business doc at rung 2. When a rewrite deliberately
drops something `old/` still does, [`FEATURE_GAP_ANALYSIS.md`](../FEATURE_GAP_ANALYSIS.md) is the
record of that — it is a normative statement about scope, not a to-do list.

**Descriptive never outranks normative.** The descriptive layer records what the code does; if it
disagrees with an invariant or a usecase, the contract wins and the *code* is the bug — unless the
contract was deliberately superseded, in which case say so and update it.

**A decision explains, a contract binds.** `decisions/` records why a choice was made and what it
forbids; the enforceable rule that results from it belongs in an invariant or a usecase. Cite the
decision for intent, cite the contract for the obligation.

## Contract status semantics

Used by `invariants/*` and `usecases/*`:

- empty or omitted `status` means `todo`
- `active` — current desired-state contract
- `deprecated` — intentionally superseded, kept for history

`status` tracks contract lifecycle, not implementation progress. Implementation progress uses the
optional fields `remediation_status` (`todo` | `in_progress` | `partially_enforced` | `enforced`)
and `remediation_notes` (short dated notes: what landed, what remains). Those four values are the
only legal ones — prose like `strong` in a status field is a drift signal, not a status.

`decisions/*` uses its own three-value `status` (`active` | `superseded` | `retired`) plus
`superseded_by`.

## Artifact classes

This table is the single owner of how to treat each path. The root `README.md` and `CLAUDE.md`
link here rather than repeating it.

| Class | Paths | How to treat them |
|---|---|---|
| Normative behaviour contracts | `old/demo/PHOTON_BUSINESS.md`, `doc/decisions/*`, `doc/invariants/*`, `{old,new}/docs/decisions/*`, `{old,new}/docs/usecases/*`, `new/kotlin/docs/architecture/{STACK,V2_BUILD_BLUEPRINT}.md`, `FEATURE_GAP_ANALYSIS.md` | Live. These define desired behaviour and architectural boundaries. |
| Descriptive maps | `doc/flows/*`, `{old,new}/docs/flows/*`, `new/kotlin/docs/reference/*`, `new/kotlin/docs/infra/*`, `old/docs/{cookbook,runbook}/*`, `new/RUN.md`, `old/CLAUDE.md` | Live, but only as good as their last verification. A doc under `doc/flows/` carries anchors and `verified_at`; the per-side `FL-00*` docs carry **neither** — that is why they are `inherited`, not `mapped`, in [`flows/INDEX.md`](flows/INDEX.md). |
| Working artifacts | `doc/plans/*`, `old/todo/*`, `old/.agents/rxa-initiative/*`, `new/kotlin/docs/SMART_GAPS.md` | Plans and backlogs for work in flight. Useful, never a contract — a plan does not describe the system, it proposes a change to it. |
| Proof & traceability | `doc/traceability/*`, `new/e2e/*`, `old/docs/observability/*` | Live. The verifier gates and the runtime/browser checklists that produce live proof. |
| Superseded-implementation record | the whole of `old/` once a subsystem has shipped in `new/` | **Not the spec, and not dead either.** `old/` is the only behavioural reference for anything `new/` has not ported yet. Where it disagrees with a `new/` contract about `new/`, the `new/` contract wins — see `FEATURE_GAP_ANALYSIS.md` for what was dropped deliberately. |
| Historical audit | `old/GAPS.md`, `old/docs/architecture/audit-evidence.md`, `old/.agents/artifacts/*` | Point-in-time findings. **Re-verify before citing** — findings here have been remediated without the file being updated. |
| Generated / compiled state | `old/graphify-out/*`, `new/.run-logs/*`, `**/build/`, `**/dist/`, `**/node_modules/`, `**/.next/` | **Ignore** during source-of-truth analysis unless the task explicitly audits build output. `graphify-out/` is a *search index* — excellent for finding where a symbol lives, never evidence of what should be. |

## Recording an intentional decision

Controversial decisions — including any shortcut you were forced to take — go into
[`decisions/`](decisions/INDEX.md) as a **new file**, so later readers can tell intent from
oversight. Check it *before* any large refactor: if the decision you want to change is recorded
there, ask the user first. The log is append-only; a superseded decision keeps its file and gains
a `superseded_by` pointer.

## Proving the layer has not rotted

```sh
bash doc/traceability/check-flow-docs.sh
```

Exits non-zero on failure, so it is usable as a gate rather than as advice.
