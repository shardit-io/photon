# The `doc/` layer — what lives here, and when to read it

*Everything an agent or a new engineer reads to orient itself is reachable from here, organised by
**kind** — what a document *is* — rather than by which part of the system it describes.*

Which document wins when two disagree is a separate question, answered by
[`SOURCE_OF_TRUTH.md`](SOURCE_OF_TRUTH.md). This file only answers *where do I look*.

**Photon has three doc trees, and this is the one that indexes the other two.** Root `doc/` holds
what is true of the whole repository — the flow registry, the cross-cutting decision ledger, the
precedence rule, the verifier. Everything scoped to one implementation stays with that
implementation: `old/docs/` for the PHP/Laravel + Next stand, `new/docs/` + `new/kotlin/docs/` for
the Kotlin rewrite. Do not copy a per-side doc up here; link it.

## Start here

| You are about to… | Read |
|---|---|
| understand what the product is for | [`old/demo/PHOTON_BUSINESS.md`](../old/demo/PHOTON_BUSINESS.md) — the product thesis (the site *is* the canvas). Still accurate for both sides |
| understand why `new/` exists and what it dropped | [`FEATURE_GAP_ANALYSIS.md`](../FEATURE_GAP_ANALYSIS.md) |
| learn how a feature actually runs, end to end | [`flows/INDEX.md`](flows/INDEX.md) — **before** you grep |
| add a capability to `new/`, or find an extension point | [`new/kotlin/docs/reference/README.md`](../new/kotlin/docs/reference/README.md) (index first, then the one reference file you need) |
| add a capability to `old/`, or find an extension point | [`old/.agents/context/AI_INDEX.md`](../old/.agents/context/AI_INDEX.md) |
| change something that looks wrong but might be deliberate | [`decisions/INDEX.md`](decisions/INDEX.md), then the per-side ledgers: [`new/docs/decisions/Index.md`](../new/docs/decisions/Index.md), [`old/docs/decisions/Index.md`](../old/docs/decisions/Index.md) |
| check whether a behaviour is required or merely current | [`new/docs/usecases/`](../new/docs/usecases/), [`old/docs/usecases/`](../old/docs/usecases/) |
| boot a stack, run tests, lint, or reach a surface | the root [`CLAUDE.md`](../CLAUDE.md) → [`new/RUN.md`](../new/RUN.md) or [`old/CLAUDE.md`](../old/CLAUDE.md) |
| prove the flow docs still pin real code | `bash doc/traceability/check-flow-docs.sh` |

## The tree

Rows marked *(empty)* hold only a `_TEMPLATE.md`: the kind has no repo-wide instance yet. That is a
gap to fill when you hit one, not a directory to delete.

| Path | Answers | Kind |
|---|---|---|
| `decisions/` | Repo-wide intentional decisions, one file each, `§`-numbered and dated | normative |
| `invariants/` | Non-negotiable system laws and architectural boundaries *(empty)* | normative |
| `usecases/` | Desired end-to-end behaviour and user-visible outcomes *(empty — the real ones are per-side)* | normative |
| `flows/` | The registry of ordered call chains for **both** sides, pinned by anchors a script can re-check | descriptive |
| `traceability/` | The verifier gates | proof |
| `plans/` | Initiatives in flight, written by `max-architect`. Created on demand, usually absent. Never a contract | working |

And the trees this one indexes:

| Path | Answers | Kind |
|---|---|---|
| `old/docs/{decisions,usecases,flows}/` | The PHP/Laravel + Next stand: 5 decisions, 6 usecases, 5 flow docs | normative + descriptive |
| `old/docs/{cookbook,runbook,observability}/` | How-to recipes, the performance-budget merge gate, rebuild-lag alerts | descriptive |
| `new/docs/{decisions,usecases,flows}/` | The Kotlin rewrite: 4 decisions, 5 usecases, 5 flow docs | normative + descriptive |
| `new/kotlin/docs/reference/` | 11 subsystem references + `README.md` index. **The best single entry point for `new/`** | descriptive |
| `new/kotlin/docs/architecture/` | `STACK.md` (locked stack — supersedes `V2_ARCHITECTURE.md` §3), `V2_ARCHITECTURE.md` (Russian, 31 §§), `V2_BUILD_BLUEPRINT.md` (47-item non-regression contract) | normative |

The **kind** column is navigational shorthand. What each kind actually obliges you to is stated
once in [`SOURCE_OF_TRUTH.md`](SOURCE_OF_TRUTH.md#artifact-classes). Do not re-derive it here.

**Numbering collides across the two sides on purpose — they were written independently.** `D-001`
is "aggregate boundaries and the non-ES perimeter" in `old/` and "multi-tenant DB-per-tenant" in
`new/`. Never cite a bare `D-00x` or `UC-00x`; always say which side.

## The rules that keep this layer usable

### Every sentence has exactly one home, and one ordered test finds it

Each directory answers **one** question. Ask these in order and stop at the first *yes* — nothing
reaches a later row that answered an earlier one:

| Ask | If yes, it lives in |
|---|---|
| 1. Would this still be true if the implementation were rewritten from scratch? | a **contract**: `invariants/` if it is a prohibition, `usecases/` if it is an outcome an actor must get |
| 2. Does it record a choice that had a real alternative, and why that one won? | `decisions/` |
| 3. Does it say A hands to B hands to C — an ordered chain? | `flows/`, where anchors let a script re-verify it |
| 4. Does it say where something lives, or what exists? | `code-map/` |
| 5. Does it say how to boot, run, test or reach a surface? | `ops/` |
| 6. Does it say how something should *look*? | `design/` |

The consequence in both directions:

- **A contract never names a class, a call order or a file path** beyond a pointer to evidence. A
  contract that names a class starts failing the day someone renames the class, and then "if the
  code and the contract disagree, the code is the bug" becomes nonsense — a rename is not a bug.
- **A descriptive doc never argues why a rule exists.** It links the contract and moves on.
  Re-arguing it creates a second, unowned copy of the law, and the copy is the one that goes stale.

Rows 3 and 4 are the pair that drifts. Measured on one real repo's map: 13 files, 253 table rows,
exactly one numbered sequence — and four files that had quietly become flow docs or invariants
under a name that permitted it.

**One flow can implement several contracts, and many flows implement none.** The relationship is
many-to-many, so the two live in separate trees and are cross-linked, not nested. Each flow doc
declares its contracts in its `<!-- flow-anchors -->` block.

### One owner per fact

Every statement has exactly one home. Other documents **link** to it; they do not restate it.
This is not tidiness — two copies of a rule drift, and then the layer actively misleads, which is
worse than having no document at all.

- A descriptive file (`flows/`, `new/kotlin/docs/reference/*`, a runbook) must never state a law as
  its own. It states the practical consequence and links the contract that owns the law.
- A decision in `decisions/` records *why* a choice was made. The rule that results from it lives
  in an invariant or a usecase.
- The root `CLAUDE.md` is an index and may summarise anything here. When a summary and the
  document it summarises disagree, the document in `doc/` wins.

If you find the same fact in two places, do not update both — delete one and link the other.

### Files stay small enough to actually read

An agent loads a doc to answer one question. A file it must read whole to answer a narrow question
is a file that gets skipped or, worse, half-read.

- **Aim for under ~25 KB**, and split by the question a file answers rather than by byte count.
  Give each part a name that reads as an answer (`where-things-live.md`, `extension-points.md`).
- **A bigger file is fine only if it answers ONE question and every answer inside it is reachable
  by heading** — it opens with a lookup table and each entry is a `###`, not a paragraph buried in
  a table cell. If a file needs a second heading level just to say what it covers, it is two files.
- **A log gets one file per entry.** One real repo's decision log was a single 302 KB file read "by
  section anchor, never whole"; needing that instruction was the signal it should have been split.
- **No table row or bullet longer than a screen.** Promote it to a subsection with a heading.

### Naming

Directories say what kind of thing they hold; files say what question they answer. No acronyms a
newcomer cannot expand, no numeric prefixes except where they encode reading order, and no
`INDEX.md` that is only a list of filenames — an index carries a one-line summary per entry or it
is not worth opening.

## Proving this layer has not rotted

```sh
bash doc/traceability/check-flow-docs.sh   # flow docs still pin real code
```

With no `mapped` flow yet it exits 0 and says so. It exits 1 the moment
[`flows/INDEX.md`](flows/INDEX.md) promises a `mapped` flow whose doc is missing or whose anchors
no longer hold — the registry's claim is what is being checked, so deleting a doc does not make it
pass.

## Known drift in the trees this file indexes

Recorded here because finding it again costs an hour each time. Fix these when you next touch the
area; do not trust them meanwhile.

- `new/kotlin/modules/README.md` said the directory is "intentionally empty of code" and told
  you to register aggregates "with Axon". **Fixed 2026-08-07** — now correctly describes nine
  domain modules and the Postgres ES engine.
- `new/kotlin/README.md` advertised a JobRunr dashboard. JobRunr was removed in favour
  of Temporal for orchestration/sagas. (Fixed 2026-08-07 — JobRunr and Axon entries marked
  removed, pointing to STACK.md.)
- `new/AGENTS.md` referenced a `doc/INDEX.md` that does not exist under `new/` — should have
  been the root `doc/INDEX.md`. (Fixed 2026-08-07.)
- `old/demo/AI.md` tells you to read `MANUAL.md`; no such file exists anywhere under `old/`. (Fixed 2026-08-07 — `MANUAL.md` reference removed.)
- `old/AGENTS.md` references `src/application/*` which is correct (it lives under
  `demo/nextjs/src/application/`). A prior audit claimed it referenced a root `src/Pages`; that
  claim was wrong — no such reference exists. Verified 2026-08-07.
- `old/demo/pkg` and `old/tests/pkg` are symlinks to `/home/user/ws/apps/photon/pkg`, which moved
  to `old/pkg` — the symlinks dangle, and the compose files bind-mount the same stale default.
