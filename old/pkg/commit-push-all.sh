#!/bin/bash
# Commit & push all packages in /home/user/rx/pkg
# Usage: ./commit-push-all.sh [commit message]

set -u

COMMIT_MSG="${1:-chore: sync changes}"
ROOT="/home/user/rx/pkg"

NPM_PACKAGES=(
  "npm/seo"
  "npm/seo-photon"
  "npm/next-data-flow"
  "npm/ui-foundation/ui"
  "npm/auth-foundation/auth"
  "npm/auth-foundation/auth-ui"
  "npm/auth-foundation/auth-photon"
  "npm/commerce-foundation/commerce"
  "npm/commerce-foundation/commerce-profile-templates"
  "npm/commerce-foundation/commerce-photon"
  "npm/photon-foundation/photon"
  "npm/photon-foundation/photon-base-kit"
  "npm/photon-foundation/photon-nextjs"
  "npm/marketplaces-foundation/photon-marketplaces-kit"
  "npm/publication-foundation/publication"
  "npm/publication-foundation/publication-photon"
  "npm/settings-foundation/settings-photon"
)

PHP_PACKAGES=(
  "php/auth"
  "php/comment"
  "php/reaction"
  "php/review"
  "php/seo"
  "php/view"
  "php/visitor-session"
  "php/seo-photon"
  "php/parties-foundation/parties"
  "php/parties-foundation/parties-listing"
  "php/parties-foundation/parties-listing-review"
  "php/parties-foundation/parties-listing-seo"
  "php/parties-foundation/parties-location"
  "php/parties-foundation/parties-membership"
  "php/publication-foundation/publication"
  "php/publication-foundation/publication-ai"
  "php/publication-foundation/publication-review"
  "php/publication-foundation/publication-seo"
  "php/publication-foundation/publication-vector-indexing"
  "php/publication-foundation/publication-seo-photon"
  "php/publication-foundation/publication-photon"
  "php/commerce-foundation/commerce-cart"
  "php/commerce-foundation/commerce-catalog"
  "php/commerce-foundation/commerce-catalog-options"
  "php/commerce-foundation/commerce-order"
  "php/commerce-foundation/commerce-pricing"
  "php/commerce-foundation/commerce-stock"
  "php/commerce-foundation/commerce-photon"
  "php/infra/filament-extensions"
  "php/infra/qdrant"
  "php/infra/spatie-medialib"
  "php/infra/spatie-medialibrary-temporary-uploads"
  "php/infra/vector-indexing"
  "php/locations-foundation/locations"
  "php/locations-foundation/locations-vector-indexing"
  "php/settings-foundation/settings"
  "php/settings-foundation/settings-photon"
  "php/taxonomy-foundation/taxonomy"
  "php/taxonomy-foundation/taxonomy-seo"
  "php/taxonomy-foundation/taxonomy-vector-indexing"
  "php/photon-foundation/photon"
  "php/photon-foundation/photon-demo-kit"
  "php/photon-foundation/photon-profiles"
)

OK=0
SKIP=0
FAIL=0
NO_REMOTE=0

process_package() {
  local rel="$1"
  local path="$ROOT/$rel"

  if [ ! -d "$path" ]; then
    echo "⚠️  $rel — directory not found, skipping"
    SKIP=$((SKIP + 1))
    return
  fi

  if [ ! -d "$path/.git" ]; then
    echo "⚠️  $rel — not a git repo, skipping"
    SKIP=$((SKIP + 1))
    return
  fi

  cd "$path" || return

  if ! git remote get-url origin >/dev/null 2>&1; then
    echo "⚠️  $rel — no remote, skipping push"
    NO_REMOTE=$((NO_REMOTE + 1))
    cd - >/dev/null
    return
  fi

  local has_changes=0
  if [ -n "$(git status --porcelain)" ]; then
    has_changes=1
  fi

  if [ "$has_changes" = "1" ]; then
    git add -A
    git commit -m "$COMMIT_MSG" --quiet
    echo "📝 $rel — committed"
  fi

  local branch
  branch=$(git symbolic-ref --short HEAD 2>/dev/null || echo "main")

  if git push origin "$branch" 2>&1 | grep -qE "(rejected|error)"; then
    echo "❌ $rel — push failed"
    FAIL=$((FAIL + 1))
  else
    echo "✅ $rel — pushed ($branch)"
    OK=$((OK + 1))
  fi

  cd - >/dev/null
}

echo "========== NPM PACKAGES =========="
for pkg in "${NPM_PACKAGES[@]}"; do
  process_package "$pkg"
done

echo ""
echo "========== PHP PACKAGES =========="
for pkg in "${PHP_PACKAGES[@]}"; do
  process_package "$pkg"
done

echo ""
echo "========== SUMMARY =========="
echo "✅ Pushed:     $OK"
echo "⚠️  Skipped:    $SKIP"
echo "🚫 No remote:  $NO_REMOTE"
echo "❌ Failed:     $FAIL"
