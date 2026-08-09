#!/usr/bin/env python3
"""One gate, many configurations — see .claude/hooks/gates.json.

Claude Code cannot force a skill to load, so this supplies the deterministic push that CLAUDE.md
alone cannot guarantee. A gate injects a "load this skill" instruction and then goes silent for
the rest of the session once the transcript proves the skill was actually invoked.

Two self-silencing traps this deliberately avoids:
  * the reminder text must never contain the Skill payload shape, or firing once would silence it;
  * gates.json must not use `skill` as a config key, or merely READING the config would silence
    every gate — hence `skillId`.

Usage: skill-gate.py <gate-id> <hook-event>
Contract: read hook JSON on stdin, print hook JSON on stdout, ALWAYS exit 0 — a hook that fails
must never block the user's tool call. Failures are reported on stderr so a broken config is
visible instead of silently disabling enforcement.
"""

import json
import os
import re
import sys

GATES_PATH = os.path.join(os.path.dirname(os.path.abspath(__file__)), "gates.json")


def load_gate(gate_id):
    with open(GATES_PATH, encoding="utf-8") as fh:
        gates = json.load(fh)
    if gate_id not in gates:
        raise KeyError(f"no such gate: {gate_id}")
    gate = gates[gate_id]
    for required in ("skillId", "message"):
        if not gate.get(required):
            raise KeyError(f"gate '{gate_id}' is missing '{required}'")
    return gate


def already_invoked(transcript_path, skill_id):
    """True only on hard evidence the skill was loaded; unreadable transcript -> remind.

    Accepts an optional scope prefix: in a monorepo the harness emits directory-scoped names
    such as `some-app:engineering-rules` for the same underlying skill file.
    """
    if not transcript_path or not os.path.isfile(transcript_path):
        return False
    needle = re.compile(r'"skill"\s*:\s*"(?:[\w.-]+:)?%s"' % re.escape(skill_id))
    try:
        with open(transcript_path, encoding="utf-8", errors="replace") as fh:
            return any(needle.search(line) for line in fh)
    except OSError:
        return False


def payload_matches(gate, payload):
    """Gates without a triggerPattern (and without triggerSubagentTypes) fire on every call.

    Two independent signals, OR-ed:
      * triggerSubagentTypes — a structural, exact match on `subagent_type`. Prose is a weak
        proxy for "this agent is going exploring"; the agent type it was spawned as is not.
      * triggerPattern — a regex over the configured text fields, for everything else.
    """
    tool_input = payload.get("tool_input")
    if not isinstance(tool_input, dict):
        tool_input = {}

    wanted_types = gate.get("triggerSubagentTypes")
    if wanted_types and str(tool_input.get("subagent_type") or "") in wanted_types:
        return True

    pattern = gate.get("triggerPattern")
    if not pattern:
        return not wanted_types  # no configured trigger at all -> always fire

    fields = gate.get("triggerFields") or list(tool_input.keys())
    haystack = " ".join(str(tool_input.get(f) or "") for f in fields)
    # Identifiers and file names carry the same words as prose, just glued: a scriptPath like
    # "map-the-billing-flow.js" should read as "map the billing flow" for matching purposes.
    haystack = re.sub(r"[-_/.]+", " ", haystack)
    return bool(re.search(pattern, haystack))


def main():
    if len(sys.argv) < 3:
        raise ValueError("usage: skill-gate.py <gate-id> <hook-event>")
    gate_id, event = sys.argv[1], sys.argv[2]
    gate = load_gate(gate_id)

    try:
        payload = json.load(sys.stdin)
    except (json.JSONDecodeError, ValueError):
        payload = {}
    if not isinstance(payload, dict):
        payload = {}

    if already_invoked(payload.get("transcript_path"), gate["skillId"]):
        return
    if not payload_matches(gate, payload):
        return

    json.dump(
        {"hookSpecificOutput": {"hookEventName": event, "additionalContext": gate["message"]}},
        sys.stdout,
    )


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:  # never break a tool call because of a reminder…
        # …but never fail silently either: a typo in gates.json would otherwise disable
        # enforcement permanently and invisibly. stderr does not block the tool call.
        print(f"skill-gate: {' '.join(sys.argv[1:2]) or '?'} disabled: {exc}", file=sys.stderr)
    sys.exit(0)
