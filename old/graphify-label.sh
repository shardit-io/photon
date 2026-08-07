#!/usr/bin/env bash
#
# Name the graph's communities with human-readable labels via the local Claude
# Code CLI (uses your Claude Pro/Max subscription — no ANTHROPIC_API_KEY needed).
#
# This is a SEPARATE, on-demand step. It runs on the existing
# graphify-out/graph.json — NO AST re-extraction, does not touch vendor/images.
# Run it after graphify-reindex.sh when new code areas show up as "Community N".
# graphify-reindex.sh then preserves these names on every future rebuild for free.
#
# Cost: a handful of Claude calls (community metadata only, not the whole graph).
set -euo pipefail

REPO="/home/user/ws/apps/photon"
export PATH="$HOME/.local/bin:$PATH"
export GRAPHIFY_NO_TIPS=1
export PYTHONHASHSEED="${PYTHONHASHSEED:-0}"
cd "$REPO"

echo "[label] naming communities via claude-cli ..."
graphify label . --backend=claude-cli

# Refresh the label cache so graphify-reindex.sh carries these names forward.
python3 - "$REPO/graphify-out/graph.json" "$REPO/graphify-out/.labels-cache.json" <<'PY' || true
import json, sys, os
graph, cache = sys.argv[1], sys.argv[2]
d = json.load(open(graph)); c = json.load(open(cache)) if os.path.exists(cache) else {}
n = 0
for node in d["nodes"]:
    nm, i = node.get("community_name"), node.get("id")
    if i and nm and not nm.startswith("Community "):
        c[i] = nm; n += 1
json.dump(c, open(cache, "w"))
print(f"[labels] cache refreshed: {n} named nodes ({len(c)} total)")
PY

echo "done. names in graph.json + GRAPH_REPORT.md; cached for future reindexes."
