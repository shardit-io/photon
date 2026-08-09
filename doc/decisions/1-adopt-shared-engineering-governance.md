---
status: active
date: 2026-08-07
superseded_by:
---

# §1. The agent-facing layer lives in one root `.claude/` + one root `doc/`, and the per-side doc trees stay where they are

## Context

Photon carries two implementations (`old/` PHP+Next, `new/` Kotlin+Next) and already had three
kinds of agent-facing material, none of them indexed together: `old/.claude/` (graphify hooks),
`old/.agents/` (rxa specs, context files), `old/docs/` and `new/docs/` (per-side decisions,
usecases, flows), plus `new/kotlin/docs/` (the richest reference set). There was no root
`CLAUDE.md`, no enforced engineering contract, and no way for a session to find out that a flow had
already been derived.

A portable governance layer — engineering-rules + flow-grounding skills, `max-architect` /
`flow-mapper` / `live-reviewer` subagents, skill gates, and a `doc/` layer with an anchor verifier —
existed from `/opt/apps/init` and had been carried here in `~/.claude/shared-data`. Adopting it
posed one real question: **the layer's own rule is "ONE `doc/`", but Photon has three doc trees with
genuinely per-side content.** Collapsing them would mean rewriting ~30 files and merging two
independently-numbered `D-00x`/`UC-00x` series; leaving them unindexed would mean the new layer
describes a repo that doesn't exist.

## Decision

Adopt the layer, with root `doc/` as the **governance and registry** tier over the existing trees
rather than a replacement for them. Root `doc/` owns what is true repo-wide: the flow registry, the
cross-cutting decision ledger, the precedence rule, and the verifier. `old/docs/`, `new/docs/` and
`new/kotlin/docs/` keep their content and are linked from `doc/INDEX.md` and
`doc/SOURCE_OF_TRUTH.md`. Nothing was copied upward.

Three consequent judgement calls, all made here rather than left implicit:

1. **A third flow status, `inherited`.** The ten pre-existing `FL-00*` docs pin code with `file://`
   links and prose — no anchor block, so nothing detects when they rot. They are too useful to
   delete and not verifiable enough to call `mapped`. `inherited` says exactly that: a lead, not
   truth; verify before acting; upgrade to `mapped` when you next touch the area.
2. **`check-flow-docs.sh` now judges the registry's claim, not the file count.** It used to exit 1
   whenever `doc/flows/` held no docs, which on day one is a permanently-red gate — and a gate that
   is always red is a gate everyone learns to ignore. It now exits 0 when
   `doc/flows/INDEX.md` claims no `mapped` flow, and exits 1 the moment the registry promises a
   `mapped` flow whose doc is missing or whose anchors fail. Deleting a doc still cannot make it
   pass, because the INDEX row is what makes the claim.
3. **`absent:` anchors get an exclusion list, not just a scope list.** In this repo the source trees
   sit beside their own build output and vendored copies (`new/kotlin/*/build/`,
   `old/pkg/npm/*/dist/`, `node_modules/`, `vendor/`), where a dead symbol survives for months.
   Without `ABSENT_EXCLUDE_DIRS` every `absent:` anchor would fire forever and the strongest
   staleness signal in the format would be worthless.

## Consequences

- **Forbidden:** copying a per-side doc into root `doc/`, and citing a bare `D-00x`/`UC-00x` without
  saying which side — the two series collide (`D-001` is "aggregate boundaries" in `old/`,
  "multi-tenant DB-per-tenant" in `new/`).
- **Cost:** two decision ledgers to check instead of one (root, then the side you are working on),
  and `doc/invariants/` + `doc/usecases/` start out holding only templates. That emptiness is
  honest — there is no repo-wide invariant written yet — but it does mean the layer is not yet
  pulling its full weight.
- **Cost:** `inherited` is a status this layer did not ship with. Anyone porting the layer onward
  should know it is a Photon addition.
- `old/.claude/settings.json` keeps its own graphify hooks; a session with cwd `old/` gets those,
  a session at the root gets the skill gates. The two do not conflict, but they are also not the
  same protection — noted as a gap, not fixed here.

## Enforced by

- `bash doc/traceability/check-flow-docs.sh` — the registry-claim and anchor rules above. Verified
  green on 2026-08-07 against an empty `mapped` set.
- `.claude/hooks/skill-gate.py` + `.claude/hooks/gates.json` — pushes `engineering-rules` on
  `SessionStart` and before `Edit|Write|NotebookEdit|Agent|Workflow`; pushes `flow-grounding` on
  exploratory subagent spawns. Verified firing on 2026-08-07 (it fired on the first `Edit` of this
  install and went silent after the skill was invoked).
- The "one owner per fact" rule in `doc/INDEX.md` — **not** mechanically enforced. Nothing detects a
  per-side doc being copied upward.
