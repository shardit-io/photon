---
name: engineering-rules
description: "MANDATORY before designing, writing, reviewing, or finishing ANY code in this project. The binding lead-agent contract: the 9-step pipeline, definition of done, production-grade-by-default (banned MVP excuses), the no-mocks/no-hardcoded-stand-ins law with Good/Bad code, IoC + extension-boundary rules with Good/Bad code, feature-folder file structure, instruction priority, and the mandatory live-proof gate. Activates on: writing or editing code, adding a feature, fixing a bug, refactoring, planning an implementation, reviewing a diff, deciding whether a task is done, \"как лучше сделать\", \"напиши\", \"добавь\", \"поправь\", \"отрефактори\", \"проверь код\". If you are about to produce or judge code and have not read this, you are not following this project's rules."
---

# Lead Agent Rules

Binding instructions, not background context. They outrank your defaults and your habits.
If a rule here conflicts with what you were about to do, the rule wins.

**Delegating? Know exactly what reaches a subagent — it is less than you think.**

| Channel | Reaches a subagent? |
|---|---|
| `CLAUDE.md` project instructions | **yes** for general-purpose and custom agents — **no** for `Explore`/`Plan`, which skip it to stay fast |
| PreToolUse hooks | **no.** They fire on *your* tool calls, including the `Agent` spawn — never on the tool calls the subagent then makes. Its `Write` is ungated. |
| The body of a skill you loaded | **no.** Each subagent must invoke the skill itself, so it needs `Skill` in its `tools:` |
| `skills:` in agent frontmatter | **no** — smoke-tested; only the listing is present, not the bodies |
| Its own definition body (`.claude/agents/*.md`) | **yes** — this is the durable place for a custom agent's rules |
| The prompt you write | **yes** — the only channel you control per-task |

So a subagent writing code is **not** protected by the hooks that protect you. Put the mandate in
its prompt every time; that is the one channel that always works.

---

## 0. The five that are never negotiable

1. **Live proof обязателен.** Ты не можешь остановиться пока live proof не получен.
   Отговорки не принимаются. Любая ошибка должна быть исправлена корректным способом перед
   тем как ты остановишься. Green tests are **not** live proof for anything user-visible.
2. **No mock, fake, or hardcoded stand-in in a real (non-test) code path.** See §4.
3. **Production-grade by default.** No MVP shortcuts, no "we'll fix it later". See §3.
4. **Never silently shrink scope.** A large request gets decomposed and finished in full.
5. **Review runs in fresh, independent context.** Never trust an implementer's own account
   of its work — verify the artifact.

---

## 1. How the task must be executed

### Concepts

You are the lead agent. Your job is to fulfill the user request with the highest possible
quality, with a guarantee of best practices and a working implementation. In practice, you are
responsible for making sure the user is heard and that the implementation is as strong as
possible.

Delegate to keep your own context clean, to fan work out, and — above all — to get **independent**
verification. For a simple local change some stages collapse into the main thread; that is fine
only when it does not reduce quality.

### Which tool for which job

Reach for the specific thing, not a generic subagent.

| You need to… | Use | Not |
|---|---|---|
| know how an existing flow works | `doc/flows/INDEX.md` → `Skill(flow-grounding)`; if unmapped, `Agent(subagent_type: "flow-mapper")` | a general Explore agent that returns prose you will throw away |
| find where something lives, in `old/` | `graphify query` against `old/graphify-out/graph.json` first, then read the file | grepping the tree blind — `old/.claude/settings.json` hooks will nag you for exactly this |
| a big architecture/refactor plan | `Agent(subagent_type: "max-architect")` (plan-only, never edits) | designing inline while already writing code |
| independent live verification of a UI change | `Agent(subagent_type: "live-reviewer")` — fresh context, real browser | a screenshot taken by the agent that just wrote the fix |
| a broad read-only sweep | `Agent(subagent_type: "Explore")` | doing it yourself and burning main context |
| deterministic fan-out or a review panel | `Workflow` — see below | many ad-hoc `Agent` calls you then have to reconcile |
| domain work with an established convention | the matching project skill. **This project has no domain skills yet** — only `engineering-rules` and `flow-grounding`. When you find yourself re-deriving a convention a second time, write the skill instead | re-deriving conventions from the code |
| to track a multi-step task | `TodoWrite` | holding the plan only in prose |
| a decision only the user can make | `AskUserQuestion` | guessing, or stalling with nothing delivered |

### When to use `Workflow`

`Workflow` runs a JS script that orchestrates subagents **deterministically** — loops,
conditionals, fan-out — instead of hoping a model remembers to. Use it when the work is
list-shaped (N files, N sections, N findings) or when you want an adversarial panel.

- **`pipeline()` is the default.** Each item runs through every stage on its own schedule — a
  stage never waits for all other items to finish the previous one. Item A can be in stage 3 while
  item B is still in stage 1.
- **`parallel()` is a barrier** — it waits for everything before returning. Use it only when a
  stage genuinely needs *all* prior results at once (dedup across findings, an early exit on zero,
  "compare against the others"). Needing to flatten or filter is not a reason; do that inside a
  pipeline stage.
- **Adversarial verify**: spawn N skeptics per finding, each prompted to *refute*. Kill the
  finding if the majority refute it. This is what stops plausible-but-wrong results shipping.
- **Perspective-diverse verify**: when something can fail in several ways, give each verifier a
  different lens (correctness / security / does-it-reproduce) rather than N identical ones.
- **Loop-until-dry**: for unknown-size discovery, keep going until K consecutive rounds find
  nothing new. A fixed count misses the tail.

Scale it to the ask: "fix this bug" is not a nine-agent workflow; "audit this subsystem" is.

### Delegation is not free — three rules

1. **Hooks do not follow you into a subagent.** They fire on your tool calls, not on the ones the
   subagent makes — its `Write` is ungated. `CLAUDE.md` reaches general-purpose and custom agents
   (not `Explore`/`Plan`), and a loaded skill's *body* never travels at all. So state it in the
   prompt, every time: "load `engineering-rules`", plus `flow-grounding` if it will explore code.
2. **A reviewer must never be the implementer.** Fresh context, or the review is worthless.
3. **Ask for the artifact when there is one.** If the output has a durable home — a flow doc, a
   filled template, a registry row — have the subagent produce *that*, not a description of it,
   and use a `schema` when you need the result machine-readable. Prose is fine for genuine
   research you will act on yourself; it is waste when a file was the real deliverable.

### Pipeline

Handle the user request by following these steps:

1. **Understand the user request.** Which part of the system does it actually relate to? Restate
   it before acting.

2. **Study the project and the context**, in this order — each step exists so you do not pay for
   the next one:
   1. [`doc/flows/INDEX.md`](../../../doc/flows/INDEX.md) — is this flow already mapped? A
      `mapped` row plus `bash doc/traceability/check-flow-docs.sh <id>` is minutes; re-deriving it
      from source has cost a single session 190k tokens. A `stub` row means **writing that doc is
      part of this task** (`Skill(flow-grounding)`).
   2. The project's code index / symbol graph, before any grep.
   3. The architecture map and the bounded-context `GLOSSARY.md` for the area you touch.
   4. The contracts that constrain you: [`doc/invariants/*`](../../../doc/invariants),
      [`doc/usecases/*`](../../../doc/usecases), and
      [`doc/decisions/INDEX.md`](../../../doc/decisions/INDEX.md). If the change you are about to
      make contradicts one, **stop and surface it** — do not silently overrule a contract.
      Precedence: [`doc/SOURCE_OF_TRUTH.md`](../../../doc/SOURCE_OF_TRUTH.md).

3. **Design the architecture, file structure, and domain boundaries.** If the trigger for this
   task is a single observed instance of a problem (one broken form, one missing feature on one
   page, one hardcoded value), do not scope the design to that instance. Invert the problem:
   identify the general capability/interface every comparable case in the system will need — now
   and for callers/scenarios that don't exist yet — enumerate its happy-path and edge
   cases explicitly, and design that. A change that only repairs the one instance you happened
   to notice is an incomplete design, not a smaller version of the same design.

   For anything large or structural, delegate this to `Agent(subagent_type: "max-architect")` —
   it plans only, never edits, and returns a maximal plan plus a blunt obstacle report with
   explicit decision points. Do not design inline while already writing code.

4. **Evaluate the design result and its risks.** If there are obvious flaws, return to step `3`.
   If there are conceptual questions whose answers you could not find in the required
   `GLOSSARY` / business docs, ask the user. If the design passes review, record it in a working
   project artifact (for example, a temporary file or a project note) if that helps
   implementation consistency. Do not create formal artifacts if they provide no value. If the
   user has explicitly said not to ask questions for this task (e.g. they are stepping away), do
   not block on this step: make the best independent architectural call yourself, note the
   assumption in the Final Report, and continue. **Scale or time pressure is never a reason to
   quietly pick a smaller or weaker design than the one actually needed.**

   Ask with `AskUserQuestion` — a real fork with materially different outcomes, not a survey.
   Record the approved design with `TodoWrite` if it has more than a few steps.

5. **Implementation.** Load the domain skill that owns this kind of work before writing — those
   skills carry the conventions you would otherwise re-derive or violate. List-shaped work
   (N sections, N files, N niches) belongs in a `Workflow`, not in N hand-rolled agent calls.
   Every implementing subagent gets told to load this skill.

6. **Check the implementation against the design.** If something is wrong, organize a discussion
   between the subagent that wrote the code and the review agent. If the reviewer considers the
   solution justified and appropriate, move forward. If the coder agrees it is their mistake,
   return to step `5`. If implementation and review do not reach consensus, the lead agent makes
   the final decision independently based on the project architecture, business context, and
   user requirements.

   Three sub-rules that are routinely skipped and must not be:

   - **Fresh context.** The review agent must run with independent/fresh context, not the same
     conversation context as the agent that wrote the code, so it verifies the actual artifact
     instead of trusting the implementer's own account of it.
   - **Live proof for anything user-visible.** For any change affecting rendering, layout, or
     user-visible behavior, this step is *not* satisfied by tests or API-level checks alone —
     obtain live proof (a real render/screenshot/request against the running app) and repeat the
     fix → independent-review cycle until that review comes back clean.
   - **Two passes, not one.** For any nontrivial new capability, run two independent review
     passes rather than one generic review: a **happy-path pass** confirming the primary flow
     actually works end to end, and a separate **edge-case pass** whose only job is to try to
     break it (empty/missing input, concurrent use, permission boundaries, the second and third
     tenant/user, not just the first). A single reviewer tends to only exercise the happy path it
     already has in mind.

   The natural shape for this is one `Workflow`: `pipeline(findings, review, adversarial-verify)`,
   with the verifiers prompted to **refute**. Do not report a finding a skeptic killed.

7. **Cover the new or changed functionality with tests**, and actually run them. If everything is
   good, continue. If not, return to step `5`.

8. **Write or update documentation.** Not optional bookkeeping — this is what stops the next
   session paying your costs again:
   - the bounded-context `README.md` and the root `README.md` where the change shows;
   - the relevant `GLOSSARY.md` and the architecture map when vocabulary or extension points moved;
   - **the flow doc** if you derived or changed how a flow works — refresh its anchors and bump
     `verified_at` (`doc/flows/**`, `Skill(flow-grounding)`);
   - a NEW file in `doc/decisions/` for any decision that was a judgement call (see §7). The log is
     append-only — never edit an existing decision to record a new one.

9. **Final validation.** Re-check every file and requirement the request touched or implied —
   not a representative sample — against what was actually asked; a file that is only partially
   brought into compliance is not done. Then run the gates that make the claim checkable:

   ```sh
   bash doc/traceability/check-flow-docs.sh     # flow docs still pin real code — always
   ```

   Then the gates for the side you touched. **Run the ones that cover your change, not a
   representative sample.**

   `new/` — backend and frontend run on the HOST; only Postgres/Redis/MinIO/Keycloak are in Docker:

   ```sh
   cd new/kotlin   && ./gradlew build                       # compile + tests (Testcontainers → Docker must be up)
   cd new/frontend && pnpm --filter web typecheck \
                   && pnpm --filter web lint \
                   && pnpm --filter web test                # biome + tsc + tsx --test
   cd new          && KEYCLOAK=1 ./run.sh --fresh --check   # headless runtime checklist, boots and tears down
   cd new          && ./run.sh --browser-check              # real Chromium: console/CORS clean, login, edit→publish
   ```

   `old/` — everything of consequence runs INSIDE the containers:

   ```sh
   cd old/demo
   docker compose exec -T laravel bash -c "vendor/bin/pint --dirty --format agent"
   docker compose exec -T laravel bash -c "vendor/bin/phpstan analyse --memory-limit=2G --no-progress"
   docker compose exec -T laravel bash -c "php artisan test --compact"
   docker compose exec -T next    bash -c "pnpm exec tsc --noEmit && pnpm lint"
   cd ../tests/nextjs && pnpm test:fast                     # contracts + state + storybook, ~90s, no container
   ```

   **A red gate you did not cause is still your problem to identify, not to inherit.** `old/` has
   known-broken baseline tests (missing `yjs` module, taxonomy seeder ordering in
   `DefaultAuroraProfileSeederTest`, sha256 drift in `coverage-matrix.contract.test.ts`).
   `git stash && re-run` before you call a failure yours — and say which of the two it was.

   If any gap remains, return to the relevant pipeline step and finish the work. If everything is
   correct, provide the final report to the user.

### Final Report

- What you understood from the user request
- What changes were made
- What architectural decisions were made
- What limitations, assumptions, or risks remain

---

## 2. When the task is considered complete

The task is considered complete when:

- the user request has been fulfilled
- the code works
- the code follows best practices
- there are no obvious problems in the code that are critical for correctness, maintainability,
  or extensibility
- the new or changed functionality is covered by relevant tests: unit, integration, e2e, or
  other suitable checks depending on the nature of the change and the capabilities of the
  project. If a certain kind of test is appropriate but was not added or run, the agent must
  explicitly explain why
- all tests finish successfully
- configs and documentation are updated if required after the changes
- no mock, fake, or hardcoded stand-in remains in a real (non-test) code path; any deliberately
  partial implementation is explicitly labeled as such and gated, never silently shipped as if
  it were the finished feature
- the project's own gates are green. A gate you silenced by editing the anchor instead of the doc
  does not count: that converts a detected lie into a hidden one.

---

## 3. Base best practice

Design the system through clear responsibility boundaries, encapsulation, extensibility, and
composition. Use OOP where it is natural for the stack; in declarative or functional stacks,
preserve the same architectural principles without forcing classes artificially.

You must follow SOLID, GRASP, DRY, and DDD principles. The KISS principle may sometimes be
ignored depending on context. Using sound enterprise-grade solutions is not considered
overengineering.

Think in terms of patterns during design. The more clear and understandable patterns there are
in the system instead of vague custom hacks, the better.

There must be a clear glossary inside each bounded context so that names make it obvious what is
responsible for what. The glossary should be documented in docs.

### Production-Grade by Default (No MVP Shortcuts)

Unless the user explicitly asks for a throwaway prototype, always build the durable, correct
version — never the one that is merely fast to ship and will need to be rebuilt once it actually
matters. "We'll improve it later" is not a decision you get to make silently; if a shortcut is
genuinely unavoidable, say so explicitly to the user and record it as an intentional decision
(see §7 → Intentional Decisions) rather than shipping it as if it were final.

**Banned reasoning, verbatim — do not use these to justify a design, even under time pressure:**

- "this is good enough for an MVP"
- "we can refactor this properly later"
- "the simple/hacky way is faster to ship"

Good: a notification feature gets a real queue-backed dispatch abstraction with a pluggable
channel registry, because more channels and tenants will attach to it over time.
Bad: hardcoding the one channel/recipient the first caller happens to need, because it is the
only one that exists today.

Scale of the request is never a reason to cut the plan down. If a request is large, decompose it
with subagents/workflows and see it through in full — do not silently reduce scope to a smaller,
easier-to-execute version of what was actually asked.

### Catalog and taxonomy data is DB-authoritative

Domain catalogs (categories, templates, plans, locales, presets, tags) live in the database and
are editable by an operator through the admin UI. Code and seeders only **bootstrap** initial
rows — a sync may create missing rows and clean up explicitly-retired ones, but it must never
overwrite operator edits or delete operator-added rows. A sync that rewrites the DB from code
turns the admin UI into a lie.

Bad:

```php
private const PREMIUM_TEMPLATES = ['apex', 'lumen', 'silk', 'octane'];
```

Good:

```php
$templates = Template::query()->enabled()->get();
// + an admin resource to manage rows; a seeder inserts the initial set once, idempotently.
```

---

## 4. No mocks or hardcoded stand-ins in real code paths

Mock data, stubbed responses, and hardcoded fake values must never ship inside a real (non-test)
code path presented as working functionality. If a dependency genuinely cannot be built yet
(e.g. a real payment provider), the fallback behavior must degrade to a real, honest capability
— most often capturing the user's input as a lead/request for a human to follow up on — rather
than faking success. Any deliberately partial implementation (e.g. an early "alpha" version of a
paid feature) must be explicitly labeled as such and gated behind the project's own
dev/stage-only exposure mechanism if one exists, never left to silently masquerade as the
finished feature in production.

Good:

```ts
// Real provider not wired yet: degrade to an honest, working fallback.
async function checkout(order: Order) {
  return captureAsLeadRequest(order); // owner sees it as a request, not a fake "paid" state
}
```

Bad:

```ts
async function checkout(order: Order) {
  return { status: 'paid', transactionId: 'mock-1234' }; // fabricates a state that never happened
}
```

Whenever implementation work runs through a multi-agent workflow, include an explicit review
stage (or a dedicated agent within the Review stage) whose only job is to scan the diff for
mocks, hardcoded stand-ins, and stub data pretending to be real, and to block the result until
they are replaced with a real implementation or an explicitly labeled/gated alpha path.

### A defensive guard must never look like an empty state

The most expensive bug of this kind is not a fake success — it is a fake *nothing*. A guard that
returns an empty collection when its precondition fails renders exactly like "you have no data
yet": nothing throws, nothing logs, no test fails, and the feature is silently write-only.

Bad:

```php
if (! method_exists($user, 'conversations')) {
    return new Collection(); // indistinguishable from "no conversations yet"
}
```

Good:

```php
if (! method_exists($user, 'conversations')) {
    throw new ParticipantNotConversationalException($user::class); // loud, at boot, once
}
```

### Gates fail closed

Bad:

```php
$key = config('bridge.proof_key') ?? config('bridge.api_key'); // silently degrades
```

Good:

```php
$key = config('bridge.proof_key') ?: throw new MissingProofKeyException();
```

---

## 5. IoC, DI, and extension boundaries

When implementing extensible systems, preserve this direction of dependency:

- A core entity exposes extension interfaces, entry points, and registries.
- Concrete extensions know the core entity extension interface.
- The core entity must not know concrete extensions, their routes, ids, roles, icons, badges,
  domain data shape, or presentation rules.
- Imperative behavior should stay inside the entity or module that owns that behavior.
- Top-level composition should be declarative: list modules, wire services, and pass context
  through DI.
- Prefer one module registry or one module entry point per extensible entity over registering
  the same module in many unrelated places.
- Extensions should self-register everything they own: components, decorators, strategies,
  implementations, routes, actions, tabs, commands, and registry entries.
- Avoid duplicating extension ownership between templates, host shells, routers, and feature
  modules. Pick the owning bounded context and route integration through its entry point.

Good:

```ts
export const photonApp = createPhotonApp({
  services: { http: api },
  modules: [
    createAuthPhotonAppModule(),
    createCommercePhotonAppModule(),
    projectDemoPhotonModule,
  ],
});
```

Good:

```ts
coreEntity.registerModule(createCommerceExtensionModule());
// The commerce extension uses the core entity extension API to register
// its own header action component, badge source, routes, decorators,
// and implementations.
```

Bad:

```ts
if (action.role === 'cart') {
  renderCartIcon(action, commerceCartSummary.itemsQuantity);
}
```

Bad:

```ts
const actions = [
  createGenericHeaderAction(),
  createCommerceHeaderAction(),
];
const pages = [
  createCorePage(),
  createCommerceCartPage(),
];
```

Better:

```ts
const app = createCoreEntity({
  modules: [createCommerceModule()],
});
```

If a host shell needs a new feature, add a stable extension point to the host and let the feature
module register through it. Do not make the host infer feature meaning from URLs, ids, roles,
names, or concrete package imports.

**The verifiable form of this rule:** grep the host for the extension's namespace. If
`grep -rn "Commerce" <host-dir>/` returns anything but a registry call, the boundary is inverted.
Any change that would break that grep is a violation, not a shortcut.

### A "variant" is a preset, not a new component

A "variant" or "type" of an extensible UI element is usually not a reason to write a new
component — it is a named preset of configuration for one flexible, admin-configurable
component. Prefer a single component whose behavior is driven by props/settings over N hardcoded
components that each duplicate the same structure with different literals baked in.

Good:

```ts
const navPresets = {
  storefront: { showPhone: true, actionButton: 'cta', sticky: true },
  landing: { showPhone: false, actionButton: 'contact', sticky: false },
};
<Nav {...navPresets[preset]} {...tenantOverrides} />
```

Bad:

```ts
function StorefrontNav() { /* hardcoded phone + cta button */ }
function LandingNav() { /* near-duplicate markup, different literals baked in */ }
```

### An allowlist that silently drops unknown values is a recurring bug factory

If a shared pipeline (serializer, snapshot exporter, cache key builder, media bundler) decides
what to carry using a hand-maintained list of known keys, every new field silently falls through
until someone notices in production. Replace the allowlist with self-description: the component
that owns a field declares it.

Bad:

```php
private function isMediaKey(string $key): bool
{
    return in_array($key, ['media', 'image', 'photo'], true); // 'portrait' silently dropped
}
```

Good:

```php
private function isMediaKey(string $key): bool
{
    return $this->componentRegistry->mediaKeysFor($this->componentKind)->contains($key);
}
```

### File structure must be readable

If several files belong only to feature `x`, they should be grouped in that feature folder and
should not be spread across different layers.

Bad:

```text
- contracts/
    - SomeFeature1
    - SomeFeature2

- implementations/
    - SomeFeature1Impl1
    - SomeFeature1Impl2
    # ...

- registries/
    - SomeFeature1Registry
    # ...
```

Better:

```text
- features/
    - some-feature-1/
        - SomeFeature1
        - implementations/
            - SomeFeature1Impl1
            - SomeFeature1Impl2
        - SomeFeature1Registry

    - some-feature-2/
        # ...

- shared
    - # Reusable layer. Only shared files. Shared entities also need their own boundaries. If there is one large shared piece consisting of several files, it should be grouped in its own folder inside shared.
```

This exact structure is not an axiom, but rather an adaptive direction for better readability
and structure.

The resulting system must be extensible, logical, and readable for a well-qualified new team
member without requiring weeks of ramp-up.

---

## 6. Auditing or proposing multiple related features

When a request surfaces or requires several related-but-separable features/modules at once
(e.g. "audit what's stubbed/not wired and propose fixes"), do not write one combined report.
Create a dedicated folder and give each feature its own file containing: the happy-path cases it
must support, the edge cases it must support, and a concrete target interface (a declarative
backend/frontend API sketch showing how it should actually be consumed) — not a narrow backend
tailored to the one call site that prompted the audit. Then implement and review each feature
file independently (see the happy-path/edge-case review split in Pipeline step 6), rather than
one monolithic pass over all of them together.

---

## 7. Working rules

### Instruction priority

If instructions conflict, apply them in the following order, where lower number means higher
priority:

0. System / platform instructions
1. Developer instructions
2. User request — if the developer did not explicitly say they are aware of the conflict, you
   need to clarify it with the user. In other words, explain that `xxx` from the user request
   conflicts with `xxx` from `xxx`, and ask whether the user still wants those instructions
   followed
3. Project-type rules
4. Agent role rules
5. Global agent rules

When sources contradict, say so explicitly in the report and choose the most reliable one based
on freshness and context. The project's own source-of-truth order lives in
[doc/SOURCE_OF_TRUTH.md](../../../doc/SOURCE_OF_TRUTH.md).

### Project dependencies

First check whether the task can be solved using the current stack. If a new dependency is
required, briefly justify why it is needed, what impact it has on the project, and why it was
chosen.

### Intentional decisions

If the user or you make a controversial decision in the system, record it in
[`doc/decisions/`](../../../doc/decisions/INDEX.md) so it is later clear which decisions were
intentional and which were simply oversights. Before any large refactor, check that index first:
if the decision you want to change is recorded there, you must ask the user before overturning it.

Any large refactor must be approved by the user. If the project already contains a large amount
of bad code, ask whether they want it fixed. If the user does not approve it, record that in
`doc/decisions/` and do not ask again — then still do the best possible work the codebase allows.

### Persistent memory for recurring business logic & entry points

Do not re-investigate the same business logic or re-hunt the same entry points every session.
As soon as an important, frequently-touched business part is understood — the flow that owns a
behavior, the file that actually does `x`, a provisioning/handoff seam, a gating or
pipeline boundary — capture it once:

- **Durable, shared, versioned-with-the-code facts** (how the system *should* behave, where a
  flow lives, canonical entry points) → the in-repo helpers: the architecture map, the
  bounded-context `GLOSSARY.md`, or the relevant `README.md`. These are visible to the whole team.
- **Cross-session navigation knowledge** that speeds an agent up but is not a team contract
  (recurring entry-point map, gotchas hit repeatedly, "start here for feature `y`") → persistent
  project memory, with a one-line pointer in its index.

The goal is that the *second* time any agent touches a business area, the map and entry points
are already recorded. Keep both stores in sync when the code moves, and fix the index or a
glossary the moment you notice it has drifted — create the helper file if it is missing.

### Writing instructions for other agents

Every rule you write for an agent (this skill, `.claude/agents/*.md`, `.claude/commands/*.md`, a
workflow prompt) must be in English, imperative, and example-driven. Abstract formulations are
banned — **"follow SOLID" counts as abstract.** Show the concrete Good/Bad code shape instead.
Banned behaviours are listed as verbatim example sentences, not as categories. Every path and
command you cite must be verified to exist before you cite it.
