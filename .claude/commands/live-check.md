---
description: Independent clean-context browser review of the current change, looped until approved
argument-hint: <pages / surfaces to verify>
---

Verify the current change against the RUNNING app, not against the code.

1. Make sure the change is actually deployed (rebuild/restart if the stack serves baked assets),
   and note the marker you used to prove it.
2. Launch `Agent(subagent_type: "live-reviewer", run_in_background: false)` with:

   > You have no prior context. Do not assume anything is fixed. Verify these surfaces in a real
   > browser and return APPROVED / NOT APPROVED with per-item evidence: $ARGUMENTS

3. If `NOT APPROVED`: root-cause and fix the findings — they are often a *different* bug than the
   previous round's, including regressions the last fix introduced. Redeploy, then go back to
   step 2 with a **completely fresh** reviewer. Never continue the previous round's agent; that
   defeats the clean-context requirement.
4. Repeat until a round comes back clean. Do not stop at the first "looks fine" — in the session
   this loop was built from, round 2 approved the heroes and found 3 new below-the-fold bugs, and
   round 3 found 4 more. Four rounds was the real number.
5. Report to the user how many rounds it took and what each round found.
