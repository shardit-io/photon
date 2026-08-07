#!/usr/bin/env bash
# =============================================================================
# Photon v2 — E2E runtime checklist (Z1).
#
# Drives every base flow of the running PROD-TOPOLOGY stack headlessly and asserts
# REAL status codes + response-body content (never a tautology). It does NOT boot
# anything itself: the stack is brought up by `run.sh` (ideally `KEYCLOAK=1 ./run.sh
# --fresh`); this script is the scripted checklist that proves the running stack
# actually renders pages and lets the studio edit — and that the known regressions
# stay fixed.
#
# RENDER assertions target the SERVER-RENDERED DOM, never the embedded hydration/RSC
# payload: the Next SSR checks (§6 public, §7 studio) STRIP every `<script>…</script>`
# (where the flight JSON lives) before matching, then assert (a) ZERO `Unknown block:`
# fallbacks and (b) the marketing-demo/photon-system component markers only the real
# components emit — testids, the hero `<h1>`/CTA, the split-layout children and the
# `<header>`/`<footer>` site frame. A blank-registry regression (a served block whose
# `module::type` the frontend registry does not know) therefore FAILS here instead of
# passing on a substring that merely lived in the hydration JSON.
#
# The tracked regressions:
#   #1 versioned-state history + preview implemented (200, real read models),
#   #2 an authenticated admin (Keycloak password grant, tenant+role claims) can WRITE
#      through the real deny-by-default HostAuthorizationPolicy while anonymous cannot,
#   #3 an unknown/unbound Host resolves to a clean 404 (not a 500),
#   #4 the dev loopback hosts (localhost / 127.0.0.1) resolve to tenant `photon`.
#
# Config is env-overridable so it works both in prod topology (Host: photon.ln) and in
# a sandbox with no /etc/hosts (Host: localhost, which regression #4 binds):
#   API_BASE       backend origin                (default http://localhost:8080)
#   SITE_HOST      bound public Host to send      (default photon.ln)
#   FRONTEND_BASE  Next public origin             (default http://localhost:3000)
#   STUDIO_PATH    studio route path on FRONTEND_BASE (default /photon-admin — the admin
#                  route; run.sh's dev stack enables NEXT_PUBLIC_PHOTON_DEMO_ACCESS so it
#                  SSRs the canvas anonymously)
#   KC_ISSUER      Keycloak realm issuer          (default http://localhost:8081/realms/photon)
#   KC_CLIENT      direct-grant public client     (default photon-web)
#   ADMIN_USER / ADMIN_PASS   demo admin creds    (default dev-admin / admin)
#   SKIP_KEYCLOAK=1  skip the write/authz + studio-read checks (bare boot, no Keycloak)
#   SKIP_FRONTEND=1  skip BOTH Next SSR render checks — public §6 + studio §7 (backend-only run)
#
# Exit code is the number of FAILED checks (0 = all green), so it composes in CI and
# in `run.sh --check`.
# =============================================================================
set -uo pipefail

API_BASE="${API_BASE:-http://localhost:8080}"
SITE_HOST="${SITE_HOST:-photon.ln}"
FRONTEND_BASE="${FRONTEND_BASE:-http://localhost:3000}"
STUDIO_PATH="${STUDIO_PATH:-/photon-admin}"
KC_ISSUER="${KC_ISSUER:-http://localhost:8081/realms/photon}"
KC_CLIENT="${KC_CLIENT:-photon-web}"
ADMIN_USER="${ADMIN_USER:-dev-admin}"
ADMIN_PASS="${ADMIN_PASS:-admin}"
# The auth FACADE (/api/auth/v1/login) authenticates by EMAIL (LoginRequest.@Email), unlike the raw
# Keycloak direct-grant in §8 which uses the KC username. Default to the dev-admin's seeded email.
ADMIN_EMAIL="${ADMIN_EMAIL:-dev-admin@photon.local}"
AGGREGATE_TYPE="content.document"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

PASS=0; FAIL=0
c_ok=$'\033[1;32m'; c_no=$'\033[1;31m'; c_dim=$'\033[2m'; c_hd=$'\033[1;36m'; c_z=$'\033[0m'

section() { printf '\n%s== %s ==%s\n' "$c_hd" "$1" "$c_z"; }
pass()  { PASS=$((PASS+1)); printf '  %sPASS%s %s\n' "$c_ok" "$c_z" "$1"; }
fail()  { FAIL=$((FAIL+1)); printf '  %sFAIL%s %s\n' "$c_no" "$c_z" "$1"; [ -n "${2:-}" ] && printf '       %s%s%s\n' "$c_dim" "$2" "$c_z"; }

# curl -> writes body to $TMP/body, echoes the numeric HTTP status. Never aborts the
# script on transport failure (returns 000), so a down service is a reported FAIL, not
# a crash. Extra args (headers, -X, -d) are passed through.
http() {
  local method="$1" url="$2"; shift 2
  local code
  # curl's -w always emits the 3-digit code (000 on connect/transport failure), so we take
  # that verbatim — no `|| echo` fallback, which would double the code. A truly empty result
  # (curl absent) degrades to 000.
  code="$(curl -sS -o "$TMP/body" -w '%{http_code}' -X "$method" "$url" "$@" 2>"$TMP/err")"
  echo "${code:-000}"
}

# Assert an exact HTTP status. On mismatch, surface the first line of the body/error.
expect_status() {
  local label="$1" want="$2" got="$3"
  if [ "$got" = "$want" ]; then pass "$label (HTTP $got)"; return 0; fi
  fail "$label — expected HTTP $want, got $got" "$(head -c 300 "$TMP/body" 2>/dev/null; head -c 200 "$TMP/err" 2>/dev/null)"
  return 1
}

# Assert the current $TMP/body contains a literal substring (real-content assertion).
expect_body() {
  local label="$1" needle="$2"
  if grep -qF -- "$needle" "$TMP/body" 2>/dev/null; then pass "$label (body ⊇ '$needle')"; return 0; fi
  fail "$label — body missing '$needle'" "$(head -c 300 "$TMP/body")"
  return 1
}

# Extract a value from $TMP/body via a python3 expression over the parsed JSON `d`.
# Prints nothing (and returns 1) on any parse/lookup failure — callers must guard.
json() { python3 -c "import json,sys
try:
    d=json.load(open('$TMP/body'))
    v=($1)
    sys.stdout.write('' if v is None else str(v))
except Exception:
    sys.exit(1)" 2>/dev/null; }

# Decode a JWT's payload claim (no signature check — we only assert claim shape).
jwt_claim() { python3 -c "import json,base64,sys
try:
    p=sys.argv[1].split('.')[1]; p+='='*(-len(p)%4)
    c=json.loads(base64.urlsafe_b64decode(p))
    v=($2)
    sys.stdout.write('' if v is None else str(v))
except Exception:
    sys.exit(1)" "$1" 2>/dev/null; }

# -----------------------------------------------------------------------------
# Rendered-DOM assertions (§6 public SSR, §7 studio SSR, §11 post-edit re-check).
# The SSR body embeds the block tree TWICE: once as real markup in <body>, and once
# as the RSC/hydration flight JSON inside <script>. Substring-matching the raw body
# (the OLD checklist's blind spot) passes on the JSON even when the DOM render is a
# broken 'Unknown block:' fallback. So we STRIP every <script>…</script> + HTML comment
# into $TMP/dom first and assert only against that server-rendered markup.
# -----------------------------------------------------------------------------

# Strip <script>…</script> (the flight/hydration payload) + HTML comments from $TMP/body → $TMP/dom.
# <template> is intentionally KEPT (Next streams deferred DOM there — it is real markup, not payload).
dom_strip() { python3 -c "import re,sys
s=open('$TMP/body',encoding='utf-8',errors='replace').read()
s=re.sub(r'<script\\b[^>]*>.*?</script>','',s,flags=re.IGNORECASE|re.DOTALL)
s=re.sub(r'<!--.*?-->','',s,flags=re.DOTALL)
open('$TMP/dom','w',encoding='utf-8').write(s)" 2>/dev/null; }

# GET an SSR url with the bound Host, strip its payload into $TMP/dom, echo the HTTP status.
fetch_dom() { local url="$1"; shift; local st; st="$(http GET "$url" "$@")"; dom_strip; echo "$st"; }

# Assert the script-stripped DOM CONTAINS a literal (rendered-only marker).
expect_dom() {
  local label="$1" needle="$2"
  if grep -qF -- "$needle" "$TMP/dom" 2>/dev/null; then pass "$label (DOM ⊇ '$needle')"; return 0; fi
  fail "$label — rendered DOM missing '$needle'" "$(head -c 200 "$TMP/dom")"
  return 1
}

# Assert the script-stripped DOM matches a Python regex (re.search, DOTALL) — for structural markers
# like a specific tag wrapping specific text.
expect_dom_re() {
  local label="$1" re="$2"
  if python3 -c "import re,sys
s=open('$TMP/dom',encoding='utf-8',errors='replace').read()
sys.exit(0 if re.search(sys.argv[1],s,re.DOTALL) else 1)" "$re" 2>/dev/null; then
    pass "$label (DOM ~ /$re/)"; return 0
  fi
  fail "$label — rendered DOM has no match for /$re/" "$(head -c 200 "$TMP/dom")"
  return 1
}

# Assert the script-stripped DOM has ZERO 'Unknown block:' fallbacks (the core render-correctness gate:
# a served block whose module::type the frontend registry does not know renders this literal).
expect_no_unknown_block() {
  local label="$1" n
  n="$(grep -oF 'Unknown block:' "$TMP/dom" 2>/dev/null | wc -l | tr -d ' ')"
  if [ "${n:-1}" = "0" ]; then pass "$label (0 'Unknown block:' in rendered DOM)"; return 0; fi
  fail "$label — rendered DOM has $n 'Unknown block:' fallback(s)" "$(grep -oE 'Unknown block: [^<"]+' "$TMP/dom" 2>/dev/null | sort -u | head)"
  return 1
}

# The SHARED render contract for the seeded default site (== old createMarketingDemoDocument): the SAME
# assertions run for the public and studio perimeters so neither can silently drift. Operates on the
# already-stripped $TMP/dom. $1 = perimeter label.
assert_home_dom() {
  local who="$1"
  expect_no_unknown_block                          "$who · zero Unknown-block fallbacks"
  # hero-spotlight (marketing-demo) — testid + the seeded <h1> title + the primary CTA anchor.
  expect_dom    "$who · hero-spotlight component markup"     'data-testid="marketing-demo-hero-spotlight"'
  expect_dom_re "$who · hero renders the seeded <h1> title"  '<h1[^>]*>\s*Edit the real website'
  expect_dom    "$who · hero primary CTA targets #builder"   'href="#builder"'
  expect_dom    "$who · hero primary CTA label"              'Enter builder mode'
  # feature-grid (marketing-demo) — testid + seeded heading.
  expect_dom    "$who · feature-grid component markup"       'data-testid="marketing-demo-feature-grid"'
  expect_dom    "$who · feature-grid seeded heading"         'One framework, two editor personalities'
  # split-layout (photon-system) — proven by its four rendered marketing-demo children (areas resolved).
  expect_dom    "$who · split-layout child · media-frame"          'data-testid="marketing-demo-media-frame"'
  expect_dom    "$who · split-layout child · rich-text"            'data-testid="marketing-demo-rich-text"'
  expect_dom    "$who · split-layout child · publication-spotlight" 'data-testid="marketing-demo-publication-spotlight"'
  expect_dom    "$who · split-layout child · media-gallery"        'data-testid="marketing-demo-media-gallery"'
  # site frame (photon-system shells) — real <header>/<footer> tags + the seeded footer copyright.
  expect_dom_re "$who · site header frame rendered"          '<header[ >]'
  expect_dom_re "$who · site footer frame rendered"          '<footer[ >]'
  expect_dom    "$who · footer carries the seeded copyright" 'Photon 2026'
}

H_HOST=(-H "Host: $SITE_HOST")

# -----------------------------------------------------------------------------
section "self-test · rendered-DOM assertions bite on a broken fixture"
# -----------------------------------------------------------------------------
# Deterministic, needs no backend/frontend: prove the §6/§7 render gate WOULD go RED on the
# retired `base-kit::` namespace. A served block the frontend registry can't resolve renders
# 'Unknown block: base-kit/…' with NO component testid; the same markers, when they live ONLY
# in the <script> flight payload / an HTML comment, must NOT be counted as rendered markup. We
# feed a captured broken DOM and assert the detectors FIRE — so a future weakening of dom_strip
# or expect_no_unknown_block is caught HERE rather than silently passing §6/§7.
cat > "$TMP/body" <<'EOF'
<html><head><script>{"t":"Edit the real website","id":"data-testid=\"marketing-demo-hero-spotlight\""}</script></head>
<body><div>Unknown block: base-kit/hero-spotlight</div><div>Unknown block: base-kit/rich-text</div>
<!-- data-testid="marketing-demo-hero-spotlight" this marker is inside a comment and must NOT count --></body></html>
EOF
dom_strip
st_n_unknown="$(grep -oF 'Unknown block:' "$TMP/dom" 2>/dev/null | wc -l | tr -d ' ')"
[ "${st_n_unknown:-0}" -ge 1 ] 2>/dev/null \
  && pass "self-test · Unknown-block detector fires on a broken DOM ($st_n_unknown found)" \
  || fail "self-test · Unknown-block detector did NOT fire on a broken fixture (expect_no_unknown_block is too weak)"
if grep -qF 'data-testid="marketing-demo-hero-spotlight"' "$TMP/dom" 2>/dev/null; then
  fail "self-test · hero testid leaked from the <script>/comment payload into the stripped DOM (dom_strip is too weak)"
else
  pass "self-test · hero testid correctly absent from the broken/stripped DOM (payload is not miscounted as render)"
fi

# -----------------------------------------------------------------------------
section "0 · backend liveness"
# -----------------------------------------------------------------------------
st="$(http GET "$API_BASE/actuator/health/liveness")"
if expect_status "liveness probe" 200 "$st"; then expect_body "liveness reports UP" '"status":"UP"'; fi
if [ "$st" != "200" ]; then
  fail "backend not reachable at $API_BASE — start it first (KEYCLOAK=1 ./run.sh --fresh --detach)"
  printf '\n%sABORT: backend down, %d checks failed.%s\n' "$c_no" "$FAIL" "$c_z"
  exit "$FAIL"
fi

# -----------------------------------------------------------------------------
section "1 · anonymous public delivery · served artifact carries the canonical contract"
# -----------------------------------------------------------------------------
st="$(http GET "$API_BASE/api/photon/v1/delivery/pages/resolve?path=/" "${H_HOST[@]}")"
if expect_status "resolve / (Host: $SITE_HOST)" 200 "$st"; then
  expect_body "resolved envelope carries a page"     '"page"'
  expect_body "resolved envelope carries a document" '"document"'
  # The frozen artifact must declare the CANONICAL marketing-demo / photon-system module::type keys the
  # frontend registry renders — across the page body AND the composed site.regions frame — and NOTHING under
  # the retired `base-kit` namespace. Asserted STRUCTURALLY (parse the tree, recurse areas[].blocks +
  # site.regions), not via a bare substring: a T1 regression re-emits `base-kit::…` here and only surfaces
  # downstream as 'Unknown block' in the SSR (§6/§7). This is the API-boundary half of that render gate.
  keys="$(python3 -c "import json
def walk(bs,o):
    for b in bs or []:
        o.append(str(b.get('module'))+'::'+str(b.get('type')))
        for a in b.get('areas') or []: walk(a.get('blocks'),o)
d=json.load(open('$TMP/body')); o=[]
walk((d.get('document') or {}).get('blocks'),o)
for r in ((d.get('site') or {}).get('regions') or {}).values():
    walk(((r or {}).get('document') or {}).get('blocks'),o)
print(chr(10).join(o))" 2>/dev/null)"
  for want in marketing-demo::hero-spotlight marketing-demo::feature-grid photon-system::split-layout \
              photon-system::site-header-shell photon-system::site-footer-shell; do
    if printf '%s\n' "$keys" | grep -qxF -- "$want"; then pass "served artifact declares $want"
    else fail "served artifact missing block key $want" "$keys"; fi
  done
  if printf '%s\n' "$keys" | grep -q '^base-kit::'; then
    fail "served artifact still emits retired base-kit:: keys" "$(printf '%s\n' "$keys" | grep '^base-kit::' | sort -u)"
  else
    pass "served artifact emits NO retired base-kit:: keys"
  fi
  # The dark-glossy aurora-current design rides the site-settings axis (the frontend resolves the theme vars from it).
  design_preset="$(json "d.get('site',{}).get('settings',{}).get('design',{}).get('presetId')")"
  [ "$design_preset" = "aurora-current" ] && pass "served site design preset is aurora-current" \
    || fail "served site design preset is '$design_preset', expected aurora-current"
fi

st="$(http GET "$API_BASE/api/photon/v1/delivery/pages" "${H_HOST[@]}")"
if expect_status "public catalog" 200 "$st"; then expect_body "catalog lists pages" '"pages"'; fi

st="$(http GET "$API_BASE/api/photon/v1/delivery/health/current-release" "${H_HOST[@]}")"
if expect_status "delivery health" 200 "$st"; then expect_body "site has a current release" '"healthy":true'; fi

# -----------------------------------------------------------------------------
section "2 · regression #4 · loopback hosts bind to tenant photon"
# -----------------------------------------------------------------------------
for h in localhost 127.0.0.1; do
  st="$(http GET "$API_BASE/api/photon/v1/delivery/pages/resolve?path=/" -H "Host: $h")"
  expect_status "resolve / via Host: $h" 200 "$st"
done

# -----------------------------------------------------------------------------
section "3 · regression #3 · unknown host fails closed to 404 (not 500)"
# -----------------------------------------------------------------------------
st="$(http GET "$API_BASE/api/photon/v1/delivery/pages/resolve?path=/" -H "Host: nonexistent.invalid")"
if expect_status "resolve unknown host" 404 "$st"; then
  expect_body "unknown host serves the packaged not-found document" '"document"'
fi

# -----------------------------------------------------------------------------
section "4 · crawler surface (domain root)"
# -----------------------------------------------------------------------------
st="$(http GET "$API_BASE/sitemap.xml" "${H_HOST[@]}")"
if expect_status "GET /sitemap.xml" 200 "$st"; then expect_body "sitemap is a urlset" '<urlset'; fi
st="$(http GET "$API_BASE/robots.txt" "${H_HOST[@]}")"
if expect_status "GET /robots.txt" 200 "$st"; then expect_body "robots names the sitemap" 'Sitemap'; fi

# -----------------------------------------------------------------------------
section "5 · localization read surface"
# -----------------------------------------------------------------------------
# Studio/admin read; may require auth depending on profile, so assert only reachability + shape here
# and re-assert it authenticated in §9 once a token exists.
st="$(http GET "$API_BASE/api/photon/v1/locales" "${H_HOST[@]}")"
case "$st" in
  200) pass "GET /locales (anonymous, HTTP 200)"; expect_body "locales payload is a list" '[' ;;
  401|403) pass "GET /locales gated to authenticated (HTTP $st)" ;;
  *) fail "GET /locales — unexpected HTTP $st" "$(head -c 200 "$TMP/body")" ;;
esac

# =============================================================================
# Next SSR render checks (§6 public, §7 studio). These run on the PRISTINE seeded
# state, BEFORE the §11 write round-trip mutates the hero title — so the seeded-copy
# markers (e.g. the hero <h1>) are still their default values here. Frontend-gated
# (SKIP_FRONTEND) and independent of Keycloak: the studio SSRs its canvas anonymously
# because run.sh's dev stack sets NEXT_PUBLIC_PHOTON_DEMO_ACCESS=true.
# =============================================================================
if [ "${SKIP_FRONTEND:-0}" = "1" ]; then
  printf '\n%sSKIP_FRONTEND=1 — skipping the Next public + studio SSR render checks (§6-§7).%s\n' "$c_dim" "$c_z"
else
# -----------------------------------------------------------------------------
section "6 · Next frontend SSR · PUBLIC perimeter renders the real default site (backend-bound)"
# -----------------------------------------------------------------------------
# BACKEND-BOUND render gate (render-honesty): the Next public page-service serves its
# FRONTEND-BUNDLED packaged fallback ONLY when the backend resolve 404s (app-page-service.ts).
# So for each host we FIRST assert the backend returns a 200 envelope (⇒ the fallback path is
# NOT active ⇒ the DOM below is the backend-served tree), THEN assert the rendered DOM is the
# real default site. The reported bug hit BOTH photon.ln and localhost, so BOTH are render-checked.
for host in "$SITE_HOST" localhost; do
  st="$(http GET "$API_BASE/api/photon/v1/delivery/pages/resolve?path=/" -H "Host: $host")"
  expect_status "backend resolve / for Host $host (render is backend-bound, not the packaged fallback)" 200 "$st"
  st="$(fetch_dom "$FRONTEND_BASE/" -H "Host: $host")"
  if expect_status "SSR GET / (Host: $host)" 200 "$st"; then
    expect_body "SSR output is an HTML document ($host)" '<html'
    bytes="$(wc -c < "$TMP/body" 2>/dev/null || echo 0)"
    [ "$bytes" -gt 1000 ] 2>/dev/null && pass "SSR document is non-trivial ($host, $bytes bytes)" || fail "SSR document suspiciously small ($host, $bytes bytes)"
    # The real component markup — zero Unknown-block fallbacks + the marketing-demo/photon-system markers.
    assert_home_dom "public/$host"
  fi
done

# -----------------------------------------------------------------------------
section "7 · Next frontend SSR · STUDIO perimeter renders the real default site"
# -----------------------------------------------------------------------------
# The studio canvas resolves every seeded block through the SAME admin registry as the public
# perimeter, so the identical render contract must hold — no Unknown-block cards in the editor.
st="$(fetch_dom "$FRONTEND_BASE$STUDIO_PATH" "${H_HOST[@]}")"
if expect_status "SSR GET $STUDIO_PATH (Host: $SITE_HOST)" 200 "$st"; then
  expect_body "studio SSR output is an HTML document" '<html'
  if grep -qF 'Access required' "$TMP/dom" 2>/dev/null; then
    # The demo-access gate is off — the studio SSRs the access-denied page, not the canvas. Surface it
    # explicitly instead of failing every marker with a confusing 'missing' message.
    fail "studio SSR returned the access-denied page — the canvas needs NEXT_PUBLIC_PHOTON_DEMO_ACCESS=true (run.sh sets it) or an admin session"
  else
    assert_home_dom "studio"
  fi
fi
fi  # SKIP_FRONTEND

if [ "${SKIP_KEYCLOAK:-0}" = "1" ]; then
  printf '\n%sSKIP_KEYCLOAK=1 — skipping the authenticated write/authz + studio-read checks (§8-§11).%s\n' "$c_dim" "$c_z"
  printf '%sWARN: §11 (the backend-edit → rendered-DOM round-trip — the ONLY check that ties a backend MUTATION to the browser pixels) is SKIPPED. §1 (canonical envelope) and the §6 backend-200 gate still require a live backend, but for full render-honesty run: KEYCLOAK=1 ./run.sh --fresh --check%s\n' "$c_no" "$c_z"
else
# -----------------------------------------------------------------------------
section "8 · regression #2 · Keycloak password grant mints an admin token"
# -----------------------------------------------------------------------------
st="$(http POST "$KC_ISSUER/protocol/openid-connect/token" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "grant_type=password" \
  --data-urlencode "client_id=$KC_CLIENT" \
  --data-urlencode "username=$ADMIN_USER" \
  --data-urlencode "password=$ADMIN_PASS")"
TOKEN=""
if expect_status "direct-grant token for $ADMIN_USER" 200 "$st"; then
  TOKEN="$(json "d['access_token']")"
  [ -n "$TOKEN" ] && pass "access_token present" || fail "access_token missing from token response"
  tenant="$(jwt_claim "$TOKEN" "c.get('tenant')")"
  [ "$tenant" = "photon" ] && pass "token 'tenant' claim == photon" || fail "token 'tenant' claim is '$tenant', expected photon"
  roles="$(jwt_claim "$TOKEN" "c.get('realm_access',{}).get('roles',[])")"
  case "$roles" in *admin*|*editor*) pass "token carries admin/editor role ($roles)";; *) fail "token missing admin/editor role" "roles=$roles";; esac
fi

# -----------------------------------------------------------------------------
section "8b · auth facade lives under the uniform /api base (moved-path regression guard)"
# -----------------------------------------------------------------------------
# BUG 1 regression: the auth module was the ONLY controller NOT under /api (it used the odd
# `/auth/v1` base), so the frontend's single `/api` base hit a NoResourceFoundException 500 on
# every browser login/register/logout/restore. The fix moved it to `/api/auth/v1` (uniform with
# every other module). Prove BOTH halves stay fixed: (a) the facade now answers under /api and
# proxies the Keycloak password grant to a real token, and (b) the OLD `/auth/v1` base is gone
# (404 — no handler mapped there), so a silent re-introduction of the split base fails here.
st="$(http POST "$API_BASE/api/auth/v1/login" "${H_HOST[@]}" \
  -H 'Content-Type: application/json' \
  --data-binary "{\"email\":\"$ADMIN_EMAIL\",\"password\":\"$ADMIN_PASS\"}")"
if expect_status "POST /api/auth/v1/login ($ADMIN_EMAIL, moved uniform /api base)" 200 "$st"; then
  facade_token="$(json "d['token']")"
  [ -n "$facade_token" ] && pass "login facade returns an access token" \
    || fail "login facade 200 but no 'token' in the body" "$(head -c 200 "$TMP/body")"
fi
st="$(http GET "$API_BASE/auth/v1/login" "${H_HOST[@]}")"
expect_status "old un-prefixed /auth/v1/login base is gone (no handler ⇒ 404)" 404 "$st"

if [ -z "$TOKEN" ]; then
  fail "no token — skipping the authenticated checks (§9-§11) that depend on it"
else
  AUTH=(-H "Authorization: Bearer $TOKEN")

# -----------------------------------------------------------------------------
section "9 · authenticated studio read (draft-aware)"
# -----------------------------------------------------------------------------
  st="$(http GET "$API_BASE/api/photon/v1/pages" "${H_HOST[@]}" "${AUTH[@]}")"
  DOC_ID=""; DOC_KEY=""
  if expect_status "studio GET /pages" 200 "$st"; then
    expect_body "page list carries pages" '"pages"'
    # Prefer the HOME page (route '/') so the write round-trip + public resolve (path=/) agree on one
    # document; fall back to the first listed page if a site ever seeds no '/' route.
    DOC_ID="$(json "next((p['id'] for p in d['pages'] if p.get('route')=='/'), d['pages'][0]['id'])")"
    DOC_KEY="$(json "next((p['key'] for p in d['pages'] if p.get('route')=='/'), d['pages'][0]['key'])")"
    [ -n "$DOC_ID" ] && pass "discovered seeded document id ($DOC_ID)" || fail "could not discover a document id from /pages"
  fi

  st="$(http GET "$API_BASE/api/photon/v1/pages/resolve?path=/" "${H_HOST[@]}" "${AUTH[@]}")"
  if expect_status "studio resolve / (draft-aware)" 200 "$st"; then
    expect_body "studio envelope exposes workspace surface" '"workspace"'
    # The studio canvas SSR 500s (ZodError) if the collaboration slot drifts from the frontend
    # `photonStudioCollaborationSchema` — a strict contract that rejects the legacy broadcast-channel provider and a
    # missing token / presence.self. This is the API-boundary half of the §7 studio RENDER gate (mirroring §1 for the
    # public envelope): pin the yjs-hocuspocus provider + session token + presence.self actor structurally so a drift
    # is diagnosed HERE with a clear message, not just as an opaque studio 500 downstream.
    collab_kind="$(json "d.get('collaboration',{}).get('provider',{}).get('kind')")"
    [ "$collab_kind" = "yjs-hocuspocus" ] && pass "studio collaboration provider is yjs-hocuspocus" \
      || fail "studio collaboration provider kind is '$collab_kind', expected yjs-hocuspocus (studio SSR would 500)"
    collab_token="$(json "d.get('collaboration',{}).get('provider',{}).get('token')")"
    [ -n "$collab_token" ] && pass "studio collaboration carries a session token" \
      || fail "studio collaboration provider.token missing (frontend schema requires a string)"
    collab_self="$(json "d.get('collaboration',{}).get('presence',{}).get('self',{}).get('id')")"
    [ -n "$collab_self" ] && pass "studio collaboration carries presence.self actor" \
      || fail "studio collaboration presence.self missing (frontend schema requires an actor object)"
  fi

  st="$(http GET "$API_BASE/api/photon/v1/locales" "${H_HOST[@]}" "${AUTH[@]}")"
  expect_status "authenticated GET /locales" 200 "$st"

# -----------------------------------------------------------------------------
section "10 · regression #1 · versioned-state history + preview"
# -----------------------------------------------------------------------------
  REV_ID=""
  if [ -n "$DOC_ID" ]; then
    st="$(http GET "$API_BASE/api/photon/v1/versioned-state/history?aggregateType=$AGGREGATE_TYPE&aggregateId=$DOC_ID" "${H_HOST[@]}" "${AUTH[@]}")"
    if expect_status "versioned-state history" 200 "$st"; then
      expect_body "history returns an entries array" '"entries"'
      n="$(json "len(d['entries'])")"
      [ -n "$n" ] && [ "$n" -gt 0 ] 2>/dev/null && pass "history has $n real entry/entries" || fail "history entries empty (expected seeded events)"
      REV_ID="$(json "d['entries'][0]['id']")"
    fi

    if [ -n "$REV_ID" ]; then
      st="$(http GET "$API_BASE/api/photon/v1/versioned-state/preview?aggregateType=$AGGREGATE_TYPE&aggregateId=$DOC_ID&lens=revision&revisionId=$REV_ID" "${H_HOST[@]}" "${AUTH[@]}")"
      if expect_status "versioned-state preview (revision lens)" 200 "$st"; then
        expect_body "preview is read-only"        '"readonly":true'
        expect_body "preview carries lens + state" '"lens"'
      fi
    else
      fail "no revision id from history — cannot exercise preview"
    fi

    # The `time` lens is a DOCUMENTED fail-closed 422 for content.document (its ES stream keeps no per-event wall-clock;
    # the studio never invokes it). Pin it so it can never silently regress into a 500 or a fabricated head-state.
    st="$(http GET "$API_BASE/api/photon/v1/versioned-state/preview?aggregateType=$AGGREGATE_TYPE&aggregateId=$DOC_ID&lens=time&timestamp=2020-01-01T00:00:00Z" "${H_HOST[@]}" "${AUTH[@]}")"
    expect_status "versioned-state preview (time lens fails closed 422, never 500)" 422 "$st"
  else
    fail "no document id — skipping history/preview"
  fi

  st="$(http GET "$API_BASE/api/photon/v1/versioned-state/releases" "${H_HOST[@]}" "${AUTH[@]}")"
  expect_status "versioned-state releases (publishing)" 200 "$st"

# -----------------------------------------------------------------------------
section "11 · regression #2 · studio WRITE through the deny-by-default policy"
# -----------------------------------------------------------------------------
  if [ -n "$DOC_KEY" ]; then
    # ONE marker draft drives everything: a unique string injected into the home hero title is asserted
    # at the AUTHZ edge twice (anonymous denied, admin permitted), then carried ALL THE WAY to the public
    # site — page publish promotes the draft, a release publish recompiles the delivery artifact, and the
    # anonymous resolve must then contain the marker. Building the draft ONCE (rather than a second draft)
    # keeps the OCC version stable across the deny/permit/publish chain.
    doc_enc="$(python3 -c "import urllib.parse,sys;print(urllib.parse.quote(sys.argv[1],safe=''))" "$DOC_KEY")"
    marker="e2e-roundtrip-$(date +%s)-$$"
    st="$(http GET "$API_BASE/api/page-studio/v1/pages/$doc_enc/state" "${H_HOST[@]}" "${AUTH[@]}")"
    if expect_status "studio document state" 200 "$st"; then
      python3 -c "import json,sys
d=json.load(open('$TMP/body'))['document']
dp=d.get('documentPayload') or {}
blocks=dp.get('blocks') or []
if blocks: blocks[0].setdefault('props',{})['title']='$marker'
print(json.dumps({'document':dp,'expectedAggregateVersion':d.get('aggregateVersion')}))" > "$TMP/draft.json" 2>/dev/null
      if [ -s "$TMP/draft.json" ]; then pass "captured document payload + marker for round-trip"; else fail "could not build draft body from state"; fi

      if [ -s "$TMP/draft.json" ]; then
        # (a) anonymous write MUST be denied by HostAuthorizationPolicy (fail-closed).
        st="$(http POST "$API_BASE/api/page-studio/v1/pages/$doc_enc/draft" "${H_HOST[@]}" -H 'Content-Type: application/json' --data-binary @"$TMP/draft.json")"
        case "$st" in 401|403) pass "anonymous draft write denied (HTTP $st, fail-closed)";; *) fail "anonymous draft write NOT denied — got HTTP $st" "$(head -c 200 "$TMP/body")";; esac

        # (b) authenticated admin write MUST be permitted (regression #2 core proof).
        draft_ver=""
        st="$(http POST "$API_BASE/api/page-studio/v1/pages/$doc_enc/draft" "${H_HOST[@]}" "${AUTH[@]}" -H 'Content-Type: application/json' --data-binary @"$TMP/draft.json")"
        case "$st" in
          200|201|202) pass "authenticated admin draft write permitted (HTTP $st)"; draft_ver="$(json "d['aggregateVersion']")";;
          401|403) fail "authenticated admin write DENIED (HTTP $st) — policy/claim misalignment" "$(head -c 200 "$TMP/body")";;
          *) fail "authenticated admin write unexpected HTTP $st" "$(head -c 200 "$TMP/body")";;
        esac

        # (c) FULL round-trip to the PUBLIC site: page publish (content) → release publish (delivery
        # recompile) → the anonymous frozen artifact carries the marker (two distinct bounded contexts).
        pub_ver=""
        if [ -n "$draft_ver" ]; then
          st="$(http POST "$API_BASE/api/page-studio/v1/pages/$doc_enc/publish" "${H_HOST[@]}" "${AUTH[@]}" -H 'Content-Type: application/json' --data-binary "{\"expectedAggregateVersion\":$draft_ver}")"
          if expect_status "authenticated page publish" 200 "$st"; then pub_ver="$(json "d['aggregateVersion']")"; fi
        fi
        if [ -n "$pub_ver" ] && [ -n "$DOC_ID" ]; then
          rel_id="$(python3 -c 'import uuid;print(uuid.uuid4())')"
          http POST "$API_BASE/api/photon/v1/versioned-state/releases" "${H_HOST[@]}" "${AUTH[@]}" -H 'Content-Type: application/json' --data-binary "{\"id\":\"$rel_id\",\"name\":\"e2e round-trip\"}" >/dev/null
          http POST "$API_BASE/api/photon/v1/versioned-state/releases/$rel_id/contents" "${H_HOST[@]}" "${AUTH[@]}" -H 'Content-Type: application/json' --data-binary "{\"contents\":[{\"aggregateType\":\"$AGGREGATE_TYPE\",\"aggregateId\":\"$DOC_ID\",\"version\":$pub_ver}]}" >/dev/null
          st="$(http POST "$API_BASE/api/photon/v1/versioned-state/releases/$rel_id/publish" "${H_HOST[@]}" "${AUTH[@]}" -H 'Content-Type: application/json' --data-binary '{}')"
          expect_status "release publish (recompile delivery artifact)" 200 "$st"
          st="$(http GET "$API_BASE/api/photon/v1/delivery/pages/resolve?path=/" "${H_HOST[@]}")"
          if expect_status "anonymous public resolve after publish" 200 "$st"; then
            expect_body "public site reflects the published studio edit" "$marker"
          fi
          # (d) The published edit must also RENDER: re-fetch the Next public home page and prove the
          # rendered DOM now carries the marker (the edited hero title) AND still has ZERO Unknown-block
          # fallbacks — the edit changed content without breaking the renderer. Frontend-gated; retried
          # briefly for release → SSR propagation.
          if [ "${SKIP_FRONTEND:-0}" != "1" ]; then
            reflected=0
            for _ in 1 2 3 4 5 6 7 8 9 10; do
              fetch_dom "$FRONTEND_BASE/" "${H_HOST[@]}" >/dev/null
              if grep -qF -- "$marker" "$TMP/dom" 2>/dev/null; then reflected=1; break; fi
              sleep 2
            done
            if [ "$reflected" = "1" ]; then
              pass "public SSR DOM reflects the published studio edit (marker in rendered DOM)"
              expect_no_unknown_block "public SSR still renders zero Unknown-block fallbacks after the edit"
            else
              fail "public SSR DOM never reflected the published edit (marker absent from rendered DOM)" "$(head -c 200 "$TMP/dom")"
            fi
          fi
        elif [ -n "$draft_ver" ]; then
          fail "could not chain page publish → release (missing OCC version)"
        fi
      fi
    fi
  else
    fail "no document key — skipping the studio write round-trip"
  fi
fi  # TOKEN
fi  # SKIP_KEYCLOAK

# -----------------------------------------------------------------------------
printf '\n%s========================================%s\n' "$c_hd" "$c_z"
if [ "$FAIL" -eq 0 ]; then
  printf '%sRUNTIME CHECKLIST GREEN — %d checks passed.%s\n' "$c_ok" "$PASS" "$c_z"
else
  printf '%sRUNTIME CHECKLIST: %d passed, %d FAILED.%s\n' "$c_no" "$PASS" "$FAIL" "$c_z"
fi
exit "$FAIL"
