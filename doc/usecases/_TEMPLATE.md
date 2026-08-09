# uc-<kebab-slug>

> A **usecase** is an outcome an actor must be able to get. Copy to `doc/usecases/uc-<slug>.md`.
> Invariants forbid; usecases oblige. If you are writing "must never", you want an invariant.
>
> Same rule as invariants: **describe the outcome, not the mechanism.** The moment you name a
> class or a call order, you have written a flow doc under the wrong name, and it will go stale
> while still looking normative.

## statement

`<Actor> can <outcome>, so that <business reason>.`

## status

`active`

## actor

<Who. Be specific — "an operator with the billing role", not "a user".>

## preconditions

<What must already be true.>

## outcome

<What the actor observes when it works. Written so a live check could confirm it — this is what
the reviewer will actually try.>

## edge cases that are part of the contract

> Not a wishlist. Each of these is a case the implementation is *obliged* to handle, and each one
> should end up as a test.

- <empty / missing input>
- <the second and third actor, not just the first>
- <concurrent use>
- <permission boundary: who must NOT get this outcome>

## remediation_status

`todo`

## remediation_notes

<Short dated notes: what landed, what remains.>

## enforced_by

<The test that proves the outcome. A usecase whose outcome no test asserts is a wish.>

## implemented_by

<Generated from the flow docs that declare `contract: uc-<slug>`. Leave empty.>
