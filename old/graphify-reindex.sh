#!/usr/bin/env bash
#
# Rebuild the full graphify AST index in one shot over the whole monorepo,
# including the package workspace now vendored in-repo at ./pkg.
#
# Since pkg is a real in-repo subtree (no longer a symlink graphify can't
# follow), a SINGLE `graphify update .` pass covers stand + packages — no
# separate package pass and no merge step. The demo/pkg & tests/pkg convenience
# symlinks are not followed by graphify, so pkg is indexed exactly once.
#
# Pure local AST — no LLM API key needed. vendor/, node_modules/ and
# .pnpm-store/ are excluded via the .graphifyignore files this repo ships;
# dist/build/out/.next/coverage are skipped by graphify's built-in _SKIP_DIRS.
#
# Output: graphify-out/graph.json is the combined stand+packages graph, so
# `graphify query "..."` works with no --graph flag.
#
# Community NAMES (from graphify-label.sh) are preserved across rebuilds with no
# token cost: this script snapshots them before the rebuild and re-applies them
# to the fresh clustering by majority vote. Genuinely new clusters stay
# "Community N" until the next graphify-label.sh run.
#
# Re-run this any time; it is idempotent.
set -euo pipefail

REPO="/home/user/ws/apps/photon"
export GRAPHIFY_NO_TIPS=1
# Deterministic louvain community ids run-to-run.
export PYTHONHASHSEED="${PYTHONHASHSEED:-0}"
# Git hooks run with a minimal PATH; make sure the graphify launcher is found.
export PATH="$HOME/.local/bin:$PATH"

GRAPH="$REPO/graphify-out/graph.json"
LABELS="$REPO/graphify-out/.labels-cache.json"

# 0. Snapshot any human community names from the current graph into the cache.
if [ -f "$GRAPH" ]; then
  python3 - "$GRAPH" "$LABELS" <<'PY' || true
import json, sys, os
graph, cache = sys.argv[1], sys.argv[2]
try:
    d = json.load(open(graph))
except Exception:
    sys.exit(0)
c = json.load(open(cache)) if os.path.exists(cache) else {}
n = 0
for node in d.get("nodes", []):
    nm, i = node.get("community_name"), node.get("id")
    if i and nm and not nm.startswith("Community "):
        c[i] = nm; n += 1
json.dump(c, open(cache, "w"))
print(f"[labels] snapshot: {n} named nodes -> cache ({len(c)} total)")
PY
fi

echo "[1/2] indexing monorepo (stand + vendored ./pkg) ..."
( cd "$REPO" && graphify update . )

# 2. Carry known community names back onto the fresh clustering (no LLM, no tokens).
if [ -f "$LABELS" ]; then
  echo "[2/2] carrying community names forward ..."
  python3 - "$GRAPH" "$LABELS" <<'PY' || true
import json, sys, os, collections
graph, cache = sys.argv[1], sys.argv[2]
c = json.load(open(cache)); d = json.load(open(graph))
votes = collections.defaultdict(collections.Counter)
for node in d["nodes"]:
    old = c.get(node.get("id"))
    if old:
        votes[node.get("community")][old] += 1
# Only carry a name when it clearly dominates the community (purity >= 0.6).
# Re-clustering can merge several differently-named sub-clusters into one;
# without this gate the majority name gets smeared onto unrelated nodes.
PURITY = 0.6
names = {}
for cid, cnt in votes.items():
    name, win = cnt.most_common(1)[0]
    if win / sum(cnt.values()) >= PURITY:
        names[cid] = name
r = 0
for node in d["nodes"]:
    cid = node.get("community")
    if cid in names:
        node["community_name"] = names[cid]; r += 1
    elif (node.get("community_name") or "").startswith("Community ") is False:
        node["community_name"] = f"Community {cid}"  # honest placeholder, not a wrong name
json.dump(d, open(graph, "w"))
print(f"[labels] carried confident names onto {r} nodes / {len(names)} communities "
      f"(low-confidence + new clusters stay 'Community N' until graphify-label.sh)")
PY
fi

echo "done. combined index at graphify-out/graph.json"
