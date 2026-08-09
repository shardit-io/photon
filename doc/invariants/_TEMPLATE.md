# inv-<kebab-slug>

> An **invariant** is a prohibition: something that must never be true of the system, no matter how
> it is implemented. Copy to `doc/invariants/inv-<slug>.md`.
>
> **Test before you write one:** would this still be true if the implementation were rewritten from
> scratch in another language? If no, it is not an invariant — it is a flow doc or a code-map entry.
>
> **An invariant never names a class, a call order, or a file path** beyond a pointer to evidence.
> A contract that names a class starts failing the day someone renames the class, and then "if the
> code and the contract disagree, the code is the bug" becomes nonsense — a rename is not a bug.

## statement

`<One sentence, in the negative. "A host must never branch on a concrete extension's identity.">`

## status

`active`

## rationale

<Why the system breaks without this. Name the failure, not the principle. "Because SOLID" is not a
rationale; "because adding the 4th module then requires editing 3 files in the host, and the 4th
one gets missed" is.>

## scope

<Where it applies, and — just as important — where it deliberately does not.>

## remediation_status

`todo`

> `todo` | `in_progress` | `partially_enforced` | `enforced`. These four values only.
> This tracks *implementation*, not the contract's own lifecycle — a contract can be `active` and
> `todo` at the same time, and usually is on the day it is written.

## remediation_notes

<Short dated notes: what landed, what remains.>

## enforced_by

<The test, gate, or lint rule that would fail if this were violated. If nothing enforces it yet,
say `nothing yet` explicitly — an unenforced invariant that looks enforced is worse than none.>

## implemented_by

<Generated from the flow docs that declare `contract: inv-<slug>` in their anchor block. Leave
empty; do not hand-maintain.>
