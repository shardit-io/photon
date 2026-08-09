# Flow: <human name>

> Copy this file to `doc/flows/<area>/<flow-id>.md`.
> Delete these quote blocks as you fill it in. Every heading below is required.
> Then run `bash doc/traceability/check-flow-docs.sh <flow-id>` — it must exit 0 before you set
> `verified_at`.
>
> **This file says HOW, never WHAT.** The requirement itself belongs to a usecase or an invariant;
> here you describe the mechanism that satisfies it and link the contract. If you catch yourself
> arguing *why* the behaviour is required, that sentence belongs in the contract, and leaving a copy
> here creates a second owner that will go stale. The test: a sentence that would still be true after
> the code is rewritten from scratch is not yours.
>
> Name the contracts you implement in the anchor block (`contract: <id>`) **and** in your row in
> [`INDEX.md`](INDEX.md) — the two must match.

**One-line answer.** <If an agent reads only one sentence, this is it.>

**Area.** <which subsystem / app / bounded context>

## Call chain

> This is the whole point of the file. An unordered list of participating classes is what the
> other docs already give you and it is NOT enough — reconstructing the *ordering* is what costs
> a session 100k+ tokens. Give the edge list, in order, with the symbol that owns each hop.
> Never cite `file:line` — line numbers here rot at ~77% per month and fail silently. Cite the
> **symbol**; the path only locates it.

1. `<symbol>` — `<path>` — what it does, and what it hands to the next hop.
2. …

## Decision points

> Where the flow branches, and on what. Retry/idempotency, dedupe, permission gates, collisions,
> feature gating. Name the symbol that makes each decision — this is where bugs live.

| Branch | Decided by | Outcomes |
|---|---|---|
| … | `<symbol>` | … |

## Extension points

> Where a new caller/module plugs in WITHOUT editing the core. Registry, contract, or event.
> If there is no extension point, say so explicitly — that is a finding, not an omission.

## Gotchas

> Things that are true, non-obvious, and have already cost someone time. Include known
> plausible-but-wrong turns: "X *looks* like it owns this, but it serves a different flow."

## Contracts this flow must honour

> Link the normative docs. The flow doc is descriptive; if it disagrees with these, the contract
> wins and the code is the bug.

- [`doc/invariants/<id>.md`](../../invariants/<id>.md)
- [`doc/usecases/<id>.md`](../../usecases/<id>.md)

## If this doc is wrong

> Do not patch one sentence and move on. Re-derive the chain, rewrite the affected sections,
> refresh the anchor block, re-run the verifier, and bump `verified_at`. A doc that sent you the
> wrong way is worse than no doc — fix it for the next agent.

<!-- flow-anchors
verified_at: YYYY-MM-DD
contract: <invariant-or-usecase-id>
symbol: <exact source text that must exist> :: <repo-relative path>
route: <route literal> :: <routes file>
const: <literal value both sides must agree on> :: <path>
behaviour: <exact test-case name> :: <test file>
absent: <symbol of a dead mechanism this doc must never re-describe>
-->
