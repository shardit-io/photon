#!/usr/bin/env bash
#
# Proves that doc/flows/*.md still describe the code that exists.
#
# Every flow doc ends in a `<!-- flow-anchors ... -->` block. Each line there is one
# mechanically checkable claim. Anchor kinds, ordered by how well they survived measured
# change over ~2-3 months of a real repo's history (ranking table: doc/flows/INDEX.md):
#
#   contract: <id>                    -> doc/invariants/<id>.md or doc/usecases/<id>.md exists
#   symbol: <needle> :: <path>        -> path exists AND contains needle
#   route: <needle> :: <path>         -> ditto (route literals: 0 renames in 72 days)
#   const: <needle> :: <path>         -> ditto (cross-repo agreed values; list once per side)
#   behaviour: <test name> :: <path>  -> test file contains that exact case name (strongest anchor)
#   absent: <needle>                  -> needle must NOT exist in either app's source
#   verified_at: YYYY-MM-DD           -> warns past MAX_AGE_DAYS; a future date is an error
#
# Exactly one space after the kind's colon, and ` :: ` separates needle from path. All matching
# is literal (grep -F): no regex escaping, no false negatives from punctuation.
#
# Usage: bash doc/traceability/check-flow-docs.sh [flow-id|area/flow-id ...]   (default: every flow doc)
# Exit:  0 all anchors hold · 1 at least one anchor is stale

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

MAX_AGE_DAYS="${MAX_AGE_DAYS:-90}"

# ─── PROJECT SETUP: this project's source roots ──────────────────────────────────────────────
# `absent:` anchors are searched inside these directories only. Missing directories are skipped
# silently.
#
# Photon is a polyglot monorepo whose source trees sit BESIDE their own build output and vendored
# dependencies (`new/kotlin/*/build/`, `old/pkg/npm/*/dist/`, `node_modules/`, `vendor/`). A dead
# symbol survives in a stale .class file, a shipped dist/ bundle and a vendored copy long after it
# left the source — so scanning those would make every `absent:` anchor fire forever. Hence the
# scope names whole trees and ABSENT_EXCLUDE_DIRS carves the non-source parts back out; adding a
# source root is safe, but never delete an exclusion to "fix" a failing anchor.
ABSENT_SCOPE=(new/kotlin new/frontend new/e2e old/demo old/pkg old/tests)
ABSENT_EXCLUDE_DIRS=(
  .git .gradle .next .turbo node_modules vendor build dist out target bin obj
  coverage storybook-static graphify-out .run-logs test-results playwright-report
)
# ─────────────────────────────────────────────────────────────────────────────────────────────

# INDEX.md is the registry and _TEMPLATE.md is the blank; neither is a flow doc.
find_flow_docs() {
  find doc/flows -type f -name '*.md' -not -name '_TEMPLATE.md' -not -name 'INDEX.md' "$@"
}

[[ -d doc/flows ]] || { echo "doc/flows does not exist — the verifier would verify nothing" >&2; exit 1; }

if (($# > 0)); then
  docs=()
  for id in "$@"; do
    id="${id%.md}"
    mapfile -t hits < <(find_flow_docs -path "*/$id.md" | sort)
    ((${#hits[@]})) || { echo "No flow doc matches: $id" >&2; exit 1; }
    docs+=("${hits[@]}")
  done
else
  mapfile -t docs < <(find_flow_docs | sort)
fi

# An empty doc set is judged against what the registry CLAIMS, because the claim is what a reader
# acts on. Deleting a doc to go green must still fail — so the check is "does INDEX.md promise a
# `mapped` flow?", not "are there files?". Counted inside the `## Registry` section only: the
# `## Status values` table above it explains the word `mapped` and would otherwise self-trigger.
mapped_rows=0
if [[ -f doc/flows/INDEX.md ]]; then
  mapped_rows="$(awk '
    /^##[[:space:]]+Registry[[:space:]]*$/ { inreg=1; next }
    /^##[[:space:]]/                       { inreg=0 }
    inreg && /^\|/ && /`mapped`/           { n++ }
    END { print n+0 }
  ' doc/flows/INDEX.md)"
fi

if ((${#docs[@]} == 0)); then
  if ((mapped_rows > 0)); then
    echo "doc/flows/INDEX.md lists $mapped_rows \`mapped\` flow(s) but no flow doc exists — the registry is lying" >&2
    exit 1
  fi
  echo "Flow registry has no \`mapped\` rows yet: nothing to verify, nothing claimed. Map a flow with Agent(subagent_type: \"flow-mapper\")."
  exit 0
fi

fail=0
checked=0
# Midnight, not now: comparing a date against the current time-of-day truncates a one-day-ahead
# stamp to age 0, so "verified tomorrow" would pass.
today_epoch="$(date -d "$(date +%F)" +%s)"

trim() { local s="$1"; s="${s#"${s%%[![:space:]]*}"}"; printf '%s' "${s%"${s##*[![:space:]]}"}"; }

for doc in "${docs[@]}"; do
  # Scan FORWARD for properly-opened `<!-- flow-anchors … -->` regions and keep the last one.
  # awk (not tac|sed) because: an unrelated multi-line HTML comment must not be swallowed, a `-->`
  # that closes nothing must be ignored, and a file with no trailing newline must still parse.
  # `tr -d '\r'` so a CRLF file behaves identically to LF.
  block="$(tr -d '\r' < "$doc" | awk '
    /^[[:space:]]*<!-- flow-anchors[[:space:]]*$/ { buf=""; inb=1; next }
    inb && /^[[:space:]]*-->[[:space:]]*$/        { last=buf; inb=0; next }
    inb                                            { buf = buf $0 "\n" }
    END { printf "%s", last }
  ')"
  if [[ -z "$block" ]]; then
    echo "STALE $doc: no <!-- flow-anchors --> block" >&2
    fail=1
    continue
  fi

  doc_anchors=0
  while IFS= read -r raw; do
    line="$(trim "$raw")"
    [[ "$line" == "<!-- flow-anchors" || "$line" == "-->" || -z "$line" ]] && continue
    if [[ "$line" != *": "* && "$line" != *":" ]]; then
      echo "STALE $doc: unparseable anchor line: $line" >&2; fail=1; continue
    fi
    kind="$(trim "${line%%:*}")"
    rest="$(trim "${line#*:}")"

    case "$kind" in
      verified_at)
        # Shape first: GNU `date -d ""` silently means "today", and `date -d "next monday"`
        # parses — either would reset the staleness clock without anyone noticing.
        if [[ ! "$rest" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]]; then
          echo "STALE $doc: verified_at must be YYYY-MM-DD, got '$rest'" >&2; fail=1; continue
        fi
        if ! d="$(date -d "$rest" +%s 2>/dev/null)"; then
          echo "STALE $doc: verified_at is not a real calendar date: $rest" >&2; fail=1; continue
        fi
        age=$(( (today_epoch - d) / 86400 ))
        if ((age < 0)); then
          echo "STALE $doc: verified_at is in the future ($rest)" >&2; fail=1
        elif ((age > MAX_AGE_DAYS)); then
          echo "WARN  $doc: verified_at is ${age}d old (>${MAX_AGE_DAYS}d)" >&2
        fi
        ;;

      contract)
        doc_anchors=$((doc_anchors + 1)); checked=$((checked + 1))
        if [[ -z "$rest" ]]; then
          echo "STALE $doc [contract]: empty contract id" >&2; fail=1
        elif [[ ! -f "doc/invariants/$rest.md" && ! -f "doc/usecases/$rest.md" ]]; then
          echo "STALE $doc: contract '$rest' not found in doc/invariants or doc/usecases" >&2; fail=1
        fi
        ;;

      symbol|route|const|behaviour)
        doc_anchors=$((doc_anchors + 1)); checked=$((checked + 1))
        # Split ONCE from the right, then prove the split is lossless: an anchor whose needle
        # legitimately contains ' :: ' must not be silently truncated into a claim we never checked.
        path="$(trim "${rest##* :: }")"
        needle="$(trim "${rest% :: *}")"
        if [[ "$rest" != *" :: "* ]]; then
          echo "STALE $doc [$kind]: missing ' :: ' separator: $rest" >&2; fail=1; continue
        fi
        if [[ -z "$needle" || -z "$path" ]]; then
          echo "STALE $doc [$kind]: empty needle or path: $rest" >&2; fail=1; continue
        fi
        if [[ ! -f "$path" ]]; then
          echo "STALE $doc [$kind]: file gone -> $path" >&2; fail=1
        elif ! grep -qF -- "$needle" "$path"; then
          echo "STALE $doc [$kind]: '$needle' no longer in $path" >&2; fail=1
        fi
        ;;

      absent)
        doc_anchors=$((doc_anchors + 1)); checked=$((checked + 1))
        if [[ -z "$rest" ]]; then
          echo "STALE $doc [absent]: empty needle" >&2; fail=1; continue
        fi
        scope=()
        for d in "${ABSENT_SCOPE[@]}"; do [[ -d "$d" ]] && scope+=("$d"); done
        excludes=()
        for d in "${ABSENT_EXCLUDE_DIRS[@]}"; do excludes+=("--exclude-dir=$d"); done
        if ((${#scope[@]})) && grep -rqF "${excludes[@]}" -- "$rest" "${scope[@]}" 2>/dev/null; then
          echo "STALE $doc [absent]: '$rest' is BACK in the codebase — the doc may describe a revived mechanism" >&2
          fail=1
        fi
        ;;

      *)
        echo "STALE $doc: unknown anchor kind '$kind' (line: $line)" >&2; fail=1
        ;;
    esac
  done <<< "$block"

  if ((doc_anchors == 0)); then
    echo "STALE $doc: anchor block contains no checkable anchors — deleting anchors is not how you go green" >&2
    fail=1
  fi
done

if ((fail)); then
  cat >&2 <<'EOF'

A stale anchor means the flow doc no longer matches the code. Do NOT patch the anchor to make
this pass. Re-derive the flow, rewrite the affected sections of the doc, refresh the anchor
block, then bump verified_at. See the "If this doc is wrong" section of the doc itself.
EOF
  exit 1
fi

echo "Flow-doc anchors passed: ${#docs[@]} doc(s), $checked anchors."
