# Intentional decisions — the append-only ledger

One file per decision, `§`-numbered, dated, never edited to record a new decision. This exists so
a later reader can tell an **intentional** choice from an **oversight** — without it, every odd
line of code looks like a bug and gets "fixed" back into the problem it was solving.

**Before any large refactor, read this index.** If the thing you want to change is recorded here,
you must ask the user before overturning it.

## File format

`doc/decisions/<N>-<kebab-slug>.md`:

```markdown
---
status: active            # active | superseded | retired
date: YYYY-MM-DD
superseded_by:            # §N, only when status: superseded
---

# §N. <Decision, stated as the rule it creates>

## Context
<What forced a choice. The alternative that was real.>

## Decision
<What was chosen, in one paragraph.>

## Consequences
<What this now forbids, and what it costs. Be honest about the cost.>

## Enforced by
<The invariant/usecase that binds it, and the test or gate that proves it — or "nothing yet".>
```

**A decision explains; a contract binds.** The enforceable rule that results from a decision
belongs in `doc/invariants/` or `doc/usecases/`. Cite the decision for intent, the contract for
the obligation.

## What belongs here

- Any choice that had a real alternative and would look wrong to someone who wasn't there.
- Any shortcut you were forced to take (see `engineering-rules` §3 — a shortcut that is not
  recorded is indistinguishable from a mistake).
- Any "keep as is" answer to a 🔴 decision point from `max-architect`.
- Any request the user declined (e.g. "don't refactor this yet") — **record it and do not ask
  again.**

## What does NOT belong here

- How something is wired today → `doc/flows/`, or the reference docs indexed by `doc/INDEX.md`.
- A law with no alternative worth discussing → `doc/invariants/`.
- A plan for future work → `doc/plans/`.
- **A decision that only concerns one implementation** → the per-side ledger, not this one:
  [`new/docs/decisions/`](../../new/docs/decisions/Index.md) (D-001…D-004) or
  [`old/docs/decisions/`](../../old/docs/decisions/Index.md) (D-001…D-005). This ledger is for
  decisions that bind the whole repository. **Check the relevant per-side ledger too** before any
  refactor — the numbering collides between the two sides, so always say which one you mean.

## The ledger

| § | Date | Decision | Status |
|---|---|---|---|
| [§1](1-adopt-shared-engineering-governance.md) | 2026-08-07 | Agent-facing layer = one root `.claude/` + one root `doc/`; per-side doc trees stay put and are indexed, not merged. Adds the `inherited` flow status; makes the anchor verifier judge the registry's claim rather than the file count | active |

> Keep this a **one file per entry** log. One real repo let it grow into a single 302 KB file that
> had to be read "by section anchor, never whole" — needing that instruction was the signal it
> should have been split years earlier.
