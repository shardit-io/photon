---
description: Maximal architecture expansion plan via the max-architect agent
argument-hint: <topic / feature / system zone>
---

Launch the `max-architect` subagent (Agent tool, subagent_type: `max-architect`,
run_in_background: false) with this task:

> Build the maximal clean expansion plan for: $ARGUMENTS

When it returns:

1. Relay the TL;DR and the plan file path to the user.
2. Show the «🔴 РЕШЕНИЯ ТРЕБУЮТСЯ» section in full. If it has ≤4 items, present
   them via AskUserQuestion — option (A), the agent's recommendation, listed
   first; user picks fix-or-keep per item.
3. For every item resolved as "keep as is", record it as a new file in
   `doc/decisions/`.
4. Implement nothing until the user resolves the decision points.
