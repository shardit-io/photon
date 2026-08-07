#!/bin/bash
# Fix .gitignore in all packages, untrack node_modules/dist/vendor, commit & push.
# Safe: uses `git rm --cached` so files stay on disk. No force-push.
# Usage: ./fix-and-push-all.sh [commit message]

set -u

COMMIT_MSG="${1:-chore: tighten .gitignore and untrack build artifacts}"
ROOT="/home/user/rx/pkg"
NPM_GITIGNORE="/tmp/gitignore-npm.txt"
PHP_GITIGNORE="/tmp/gitignore-php.txt"

NPM_PACKAGES=(
  "npm/seo" "npm/seo-photon" "npm/next-data-flow"
  "npm/ui-foundation/ui"
  "npm/auth-foundation/auth" "npm/auth-foundation/auth-ui" "npm/auth-foundation/auth-photon"
  "npm/commerce-foundation/commerce" "npm/commerce-foundation/commerce-profile-templates" "npm/commerce-foundation/commerce-photon"
  "npm/photon-foundation/photon" "npm/photon-foundation/photon-base-kit" "npm/photon-foundation/photon-nextjs"
  "npm/marketplaces-foundation/photon-marketplaces-kit"
  "npm/publication-foundation/publication" "npm/publication-foundation/publication-photon"
  "npm/settings-foundation/settings-photon"
)

PHP_PACKAGES=(
  "php/auth" "php/comment" "php/reaction" "php/review" "php/seo" "php/view" "php/visitor-session" "php/seo-photon"
  "php/parties-foundation/parties" "php/parties-foundation/parties-listing" "php/parties-foundation/parties-listing-review"
  "php/parties-foundation/parties-listing-seo" "php/parties-foundation/parties-location" "php/parties-foundation/parties-membership"
  "php/publication-foundation/publication" "php/publication-foundation/publication-ai" "php/publication-foundation/publication-review"
  "php/publication-foundation/publication-seo" "php/publication-foundation/publication-vector-indexing"
  "php/publication-foundation/publication-seo-photon" "php/publication-foundation/publication-photon"
  "php/commerce-foundation/commerce-cart" "php/commerce-foundation/commerce-catalog" "php/commerce-foundation/commerce-catalog-options"
  "php/commerce-foundation/commerce-order" "php/commerce-foundation/commerce-pricing" "php/commerce-foundation/commerce-stock"
  "php/commerce-foundation/commerce-photon"
  "php/infra/filament-extensions" "php/infra/qdrant" "php/infra/spatie-medialib"
  "php/infra/spatie-medialibrary-temporary-uploads" "php/infra/vector-indexing"
  "php/locations-foundation/locations" "php/locations-foundation/locations-vector-indexing"
  "php/settings-foundation/settings" "php/settings-foundation/settings-photon"
  "php/taxonomy-foundation/taxonomy" "php/taxonomy-foundation/taxonomy-seo" "php/taxonomy-foundation/taxonomy-vector-indexing"
  "php/photon-foundation/photon" "php/photon-foundation/photon-demo-kit" "php/photon-foundation/photon-profiles"
)

OK=0
SKIP=0
PUSH_FAIL=0
NEED_FORCE=()

NPM_UNTRACK=("node_modules" "dist" "build" "out" ".next" ".turbo" ".cache" "coverage")
PHP_UNTRACK=("vendor")

process_package() {
  local rel="$1"
  local kind="$2"
  local path="$ROOT/$rel"
  local template
  local untrack_dirs

  if [ "$kind" = "npm" ]; then
    template="$NPM_GITIGNORE"
    untrack_dirs=("${NPM_UNTRACK[@]}")
  else
    template="$PHP_GITIGNORE"
    untrack_dirs=("${PHP_UNTRACK[@]}")
  fi

  if [ ! -d "$path" ]; then
    echo "⚠️  $rel — not found, skipping"
    SKIP=$((SKIP + 1))
    return
  fi

  if [ ! -d "$path/.git" ]; then
    echo "⚠️  $rel — not a git repo, skipping"
    SKIP=$((SKIP + 1))
    return
  fi

  cd "$path" || return

  # Replace .gitignore with template
  cp "$template" .gitignore

  # Untrack listed directories (cached only — files stay on disk)
  local removed_any=0
  for dir in "${untrack_dirs[@]}"; do
    if git ls-files --error-unmatch "$dir" >/dev/null 2>&1 || \
       [ -n "$(git ls-files "$dir/" 2>/dev/null | head -1)" ]; then
      git rm -r --cached --quiet "$dir" 2>/dev/null && removed_any=1
    fi
  done

  # Untrack any committed .env files (but never delete the file from disk)
  for envfile in $(git ls-files | grep -E '(^|/)\.env(\..*)?$' || true); do
    git rm --cached --quiet "$envfile" 2>/dev/null && removed_any=1
  done

  # Stage gitignore + any deletions
  git add .gitignore
  git add -A

  if git diff --cached --quiet; then
    echo "✓  $rel — already clean"
  else
    git commit -m "$COMMIT_MSG" --quiet
    echo "📝 $rel — committed"
  fi

  # Try regular push (no force)
  local branch
  branch=$(git symbolic-ref --short HEAD 2>/dev/null || echo "main")

  local push_output
  push_output=$(git push origin "$branch" 2>&1)
  if echo "$push_output" | grep -qE "(rejected|non-fast-forward)"; then
    echo "🚫 $rel — needs FORCE push (skipped, see end of run)"
    NEED_FORCE+=("$rel")
    PUSH_FAIL=$((PUSH_FAIL + 1))
  elif echo "$push_output" | grep -qE "error|fatal"; then
    echo "❌ $rel — push error: $(echo "$push_output" | grep -E 'error|fatal' | head -1)"
    PUSH_FAIL=$((PUSH_FAIL + 1))
  else
    echo "✅ $rel — pushed"
    OK=$((OK + 1))
  fi

  cd - >/dev/null
}

echo "========== NPM PACKAGES =========="
for pkg in "${NPM_PACKAGES[@]}"; do
  process_package "$pkg" "npm"
done

echo ""
echo "========== PHP PACKAGES =========="
for pkg in "${PHP_PACKAGES[@]}"; do
  process_package "$pkg" "php"
done

echo ""
echo "========== SUMMARY =========="
echo "✅ Pushed:        $OK"
echo "⚠️  Skipped:       $SKIP"
echo "🚫 Need force:    $PUSH_FAIL"

if [ ${#NEED_FORCE[@]} -gt 0 ]; then
  echo ""
  echo "Packages requiring force push (NOT pushed):"
  for pkg in "${NEED_FORCE[@]}"; do
    echo "  - $pkg"
  done
fi
