#!/usr/bin/env bash
#
# sync-photon-kit — build an @init/<pkg> foundation package and rsync its src+dist
# into BOTH the demo and tests Next.js node_modules mirrors.
#
# Why: the consumer dev servers load each package's prebuilt dist at runtime and
# scan its src for Tailwind @source. A source edit is therefore invisible until
# both src AND dist are rebuilt and copied into every mirror (see CLAUDE.md
# "Critical: package dist must be rebuilt and committed"). The existing
# demo/nextjs/scripts/sync-photon-kits.mjs only regenerates the installable-kit
# LIST — it does not materialise dist/src. This scripts that manual step.
#
# Usage:
#   tests/nextjs/scripts/sync-photon-kit.sh <pkg> [--no-build]
#   pnpm sync:kit <pkg> [--no-build]            # from tests/nextjs
#
# Examples:
#   tests/nextjs/scripts/sync-photon-kit.sh photon-nextjs
#   tests/nextjs/scripts/sync-photon-kit.sh photon --no-build
#
# Env:
#   PHOTON_PKG_ROOT   override the package workspace root (default /home/user/ws/apps/photon/pkg/npm)
#
set -euo pipefail

pkg="${1:-}"
if [ -z "$pkg" ] || [ "$pkg" = "-h" ] || [ "$pkg" = "--help" ]; then
	echo "usage: sync-photon-kit <pkg> [--no-build]   (e.g. photon-nextjs)" >&2
	exit 2
fi
pkg="${pkg#@init/}" # tolerate a scoped @init/<pkg> argument

build=1
if [ "${2:-}" = "--no-build" ]; then
	build=0
fi

script_dir="$(cd "$(dirname "$0")" && pwd)"
repo_root="$(cd "$script_dir/../../.." && pwd)" # tests/nextjs/scripts -> repo root
pkg_root="${PHOTON_PKG_ROOT:-/home/user/ws/apps/photon/pkg/npm}"

# Resolve the package source directory by name, confirming its package.json name
# is exactly @init/<pkg> so we never sync the wrong tree.
src=""
while IFS= read -r candidate; do
	name="$(node -e 'try{process.stdout.write(require(process.argv[1]).name||"")}catch{}' "$candidate/package.json" 2>/dev/null || true)"
	if [ "$name" = "@init/$pkg" ]; then
		src="$candidate"
		break
	fi
done < <(find "$pkg_root" -maxdepth 3 -type d -name "$pkg" 2>/dev/null)

if [ -z "$src" ]; then
	echo "error: no @init/$pkg package source found under $pkg_root" >&2
	exit 1
fi
echo "package: @init/$pkg  ($src)"

if [ "$build" = 1 ]; then
	echo "building @init/$pkg…"
	(cd "$src" && pnpm build)
else
	echo "skipping build (--no-build)"
fi

synced=0
for app in demo/nextjs tests/nextjs; do
	pnpm_dir="$repo_root/$app/node_modules/.pnpm"
	if [ ! -d "$pnpm_dir" ]; then
		echo "  $app: no node_modules/.pnpm — skip (run pnpm install)"
		continue
	fi
	while IFS= read -r mirror; do
		dest="$mirror/node_modules/@init/$pkg"
		[ -d "$dest" ] || continue
		for sub in dist src; do
			if [ -d "$src/$sub" ]; then
				mkdir -p "$dest/$sub"
				rsync -a --delete "$src/$sub/" "$dest/$sub/"
			fi
		done
		echo "  synced -> $app  (${dest#"$repo_root"/})"
		synced=$((synced + 1))
	done < <(find "$pnpm_dir" -maxdepth 5 -type d -name "@init+$pkg@file*" 2>/dev/null)
done

if [ "$synced" -eq 0 ]; then
	echo "error: no @init+$pkg@file* mirror found in either app (run pnpm install?)" >&2
	exit 1
fi
echo "done: @init/$pkg synced to $synced mirror dir(s)."
