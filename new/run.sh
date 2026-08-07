#!/usr/bin/env bash
# =============================================================================
# Photon v2 — dev launcher in PROD TOPOLOGY.
#
# Brings up the local stack so DEV shows exactly what PROD will show: tenancy ON,
# ONE real provisioned tenant with its own DOMAIN (photon.ln), resolved by the
# request HOST exactly like prod. There is NO dev-only code path — dev runs the
# SAME code as prod; only config differs (tenancy on, seed on, dev DB creds, the
# pre-existing permissive dev HTTP security).
#
# What it does:
#   1. ensures photon.ln (+ studio./api. subdomains) resolve to 127.0.0.1
#      (/etc/hosts by default; dnsmasq wildcard with --wildcard);
#   2. starts the backing services (postgres, redis, minio+createbucket; keycloak
#      + temporal optional) from kotlin/compose.dev.yml and waits for health;
#   3. runs the Spring Boot backend with the `dev` profile (tenancy ON + seed ON),
#      waits for http://localhost:8080/actuator/health;
#   4. the backend SEEDS the one tenant on startup (idempotent) — provision DB +
#      per-tenant Flyway, control-plane host->tenant binding, in-tenant site +
#      home page + published release compiled to the delivery artifact — so an
#      anonymous GET for Host: photon.ln serves the seeded home page;
#   5. starts the Next frontend (pnpm --filter web dev on :3000) unless --no-frontend;
#   6. optionally runs a Caddy reverse proxy on :80 (photon.ln -> :3000,
#      api.photon.ln -> :8080) with --proxy so the URLs need no port.
#
# Usage:  ./run.sh [flags]
#   --fresh        docker compose down -v first (WIPES DB volumes) -> Flyway
#                  re-migrates and the tenant is re-seeded from scratch.
#   --no-frontend  do not start the Next frontend.
#   --no-seed      do not run the tenant seed (PHOTON_SEED_ENABLED=false).
#   --detach       start everything in the background and return (do not wait).
#   --wildcard     configure dnsmasq for *.photon.ln instead of per-host /etc/hosts.
#   --proxy        also run a Caddy reverse proxy on :80 (optional; needs `caddy`).
#   --check        after the stack is up, run the E2E runtime checklist
#                  (e2e/runtime-checklist.sh) headlessly, then tear down and exit
#                  with its status (0 = all flows green). Composes with --fresh /
#                  KEYCLOAK=1 (KEYCLOAK=1 enables the authenticated write/authz checks).
#   --browser-check after the stack is up, run the REAL-BROWSER checklist
#                  (e2e/browser-checklist.mjs, headless Chromium) — the browser-level
#                  guard curl/SSR checks cannot give: zero CORS/console errors, UI
#                  login, a studio edit->publish reflected on the public home, and a
#                  real 404. Then tear down and exit with its status. Composes with
#                  --fresh; needs KEYCLOAK=1 for the login + studio-write gates.
#   -h, --help     show this help.
# =============================================================================
set -euo pipefail

# ---- paths -------------------------------------------------------------------
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
KOTLIN_DIR="$ROOT_DIR/kotlin"
FRONTEND_DIR="$ROOT_DIR/frontend"
WEB_ENV_FILE="$FRONTEND_DIR/apps/web/.env.local"
COMPOSE_FILE="$KOTLIN_DIR/compose.dev.yml"
CADDYFILE="$ROOT_DIR/Caddyfile"
LOG_DIR="$ROOT_DIR/.run-logs"

# ---- config ------------------------------------------------------------------
PRIMARY_DOMAIN="photon.ln"
SUBDOMAINS=("studio.$PRIMARY_DOMAIN" "api.$PRIMARY_DOMAIN")
HOSTS_MARKER="# >>> photon.ln dev (run.sh) >>>"
HOSTS_MARKER_END="# <<< photon.ln dev (run.sh) <<<"

BACKEND_PORT=8080
FRONTEND_PORT=3000
KEYCLOAK_PORT=8081
MINIO_CONSOLE_PORT=9001
TEMPORAL_UI_PORT=8233

# ---- flags -------------------------------------------------------------------
FRESH=false; NO_FRONTEND=false; NO_SEED=false; DETACH=false; WILDCARD=false; PROXY=false; CHECK=false; BROWSER_CHECK=false
for arg in "$@"; do
  case "$arg" in
    --fresh) FRESH=true ;;
    --no-frontend) NO_FRONTEND=true ;;
    --no-seed) NO_SEED=true ;;
    --detach) DETACH=true ;;
    --wildcard) WILDCARD=true ;;
    --proxy) PROXY=true ;;
    --check) CHECK=true ;;
    --browser-check) BROWSER_CHECK=true ;;
    -h|--help) sed -n '2,45p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) echo "Unknown flag: $arg (try -h)"; exit 2 ;;
  esac
done

log()  { printf '\033[1;36m[run]\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[run]\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31m[run] ERROR:\033[0m %s\n' "$*" >&2; exit 1; }

mkdir -p "$LOG_DIR"

# =============================================================================
# 1) local DNS — photon.ln (+ subdomains) -> 127.0.0.1
# =============================================================================
configure_hosts() {
  local all_hosts=("$PRIMARY_DOMAIN" "${SUBDOMAINS[@]}")

  # Already resolvable? Check EVERY host — photon.ln resolving does NOT imply studio./api. do (a user may
  # have hand-added only the apex, or a wildcard covers the apex but not this non-wildcard run). Only skip
  # when ALL of them resolve; otherwise fall through and (re)add the marked block so none are left dangling.
  local missing=false
  for h in "${all_hosts[@]}"; do
    getent hosts "$h" >/dev/null 2>&1 || { missing=true; break; }
  done
  if ! $missing; then
    log "DNS: ${all_hosts[*]} already resolve — leaving /etc/hosts untouched."
    return 0
  fi

  local block="$HOSTS_MARKER"$'\n'
  for h in "${all_hosts[@]}"; do block+="127.0.0.1 $h"$'\n'; done
  block+="$HOSTS_MARKER_END"

  log "DNS: adding ${all_hosts[*]} -> 127.0.0.1 to /etc/hosts (needs sudo)."
  if grep -qF "$HOSTS_MARKER" /etc/hosts 2>/dev/null; then
    log "DNS: photon.ln block already present in /etc/hosts."
    return 0
  fi
  if command -v sudo >/dev/null 2>&1; then
    if printf '\n%s\n' "$block" | sudo tee -a /etc/hosts >/dev/null 2>&1; then
      log "DNS: /etc/hosts updated."
      return 0
    fi
  fi
  warn "DNS: could not edit /etc/hosts automatically. Paste this block yourself (needs root):"
  printf '\n%s\n\n' "$block" >&2
}

configure_dnsmasq() {
  if ! command -v dnsmasq >/dev/null 2>&1; then
    warn "--wildcard: dnsmasq not found. Install it, then add:  address=/$PRIMARY_DOMAIN/127.0.0.1"
    warn "  to /etc/dnsmasq.d/photon.conf and restart dnsmasq (and point your resolver at 127.0.0.1)."
    return 0
  fi
  local conf="/etc/dnsmasq.d/photon.conf"
  log "--wildcard: configuring dnsmasq for *.$PRIMARY_DOMAIN -> 127.0.0.1 ($conf, needs sudo)."
  echo "address=/$PRIMARY_DOMAIN/127.0.0.1" | sudo tee "$conf" >/dev/null
  sudo systemctl restart dnsmasq 2>/dev/null || sudo service dnsmasq restart 2>/dev/null \
    || warn "dnsmasq installed but could not restart it — restart it manually."
}

if $WILDCARD; then configure_dnsmasq; else configure_hosts; fi

# =============================================================================
# 2) backing services (postgres, redis, minio + createbucket; keycloak/temporal optional)
# =============================================================================
command -v docker >/dev/null 2>&1 || die "docker is required."
[ -f "$COMPOSE_FILE" ] || die "compose file not found: $COMPOSE_FILE"

# Optional stacks: enable with KEYCLOAK=1 / TEMPORAL=1 in the environment.
CORE_SERVICES=(postgres redis minio)
[ "${KEYCLOAK:-0}" = "1" ] && CORE_SERVICES+=(keycloak)
[ "${TEMPORAL:-0}" = "1" ] && CORE_SERVICES+=(temporal temporal-ui)

# Spring profiles: always `dev`; KEYCLOAK=1 additively activates the `keycloak` overlay
# (application-keycloak.yml) so the login facade + resource-server decoder point at the
# compose Keycloak. Without it neither issuer property is set (facade 503, no JWT decoder),
# and the app still boots and serves anonymous reads — no forked auth model, only config.
SPRING_PROFILES="dev"
[ "${KEYCLOAK:-0}" = "1" ] && SPRING_PROFILES="dev,keycloak"

if $FRESH; then
  log "--fresh: docker compose down -v (wipes DB/redis/minio volumes)."
  docker compose -f "$COMPOSE_FILE" down -v --remove-orphans || true
fi

# ---- DB / Redis / S3 env — set BEFORE `compose up` so compose (which reads these
#      + kotlin/.env) and the bootRun JVM below use the IDENTICAL host DB port.
#      A co-hosted project may already publish 5432; pick the first free host port
#      (the container is always 5432 internally, only the host mapping moves). This
#      runs AFTER the --fresh down so a previous photon-dev postgres has released
#      its port. An explicit DB_PORT in the environment always wins.
# port_free() must return the CONNECTION test itself (true = nothing listening).
port_free() { ! (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; }
export DB_HOST="${DB_HOST:-localhost}"
if [ -z "${DB_PORT:-}" ]; then
  DB_PORT=5432
  for cand in 5432 5433 5434 5435; do
    if port_free "$cand"; then DB_PORT="$cand"; break; fi
  done
  [ "$DB_PORT" != 5432 ] && warn "Host port 5432 is busy — using $DB_PORT for Postgres (override with DB_PORT=…)."
fi
export DB_PORT
export DB_NAME="${DB_NAME:-photon}"
export DB_USERNAME="${DB_USERNAME:-photon}"
export DB_PASSWORD="${DB_PASSWORD:-photon}"
export REDIS_HOST="${REDIS_HOST:-localhost}"
export S3_ENDPOINT="${S3_ENDPOINT:-http://localhost:9000}"
log "Postgres host port: $DB_PORT"

log "Starting backing services: ${CORE_SERVICES[*]} (waiting for health)…"
docker compose -f "$COMPOSE_FILE" up -d --wait "${CORE_SERVICES[@]}"
# createbucket is a one-shot (depends on minio healthy); run it after minio is up.
docker compose -f "$COMPOSE_FILE" up -d createbucket >/dev/null 2>&1 || true
log "Backing services healthy."

# =============================================================================
# 3) backend — Spring Boot, dev profile (tenancy ON + seed ON), on :8080
# =============================================================================
# DB / Redis / S3 env are exported EARLIER (before `docker compose up`) so compose
# and this bootRun agree on the SAME host port — see setup_db_env() above.
# The dev run seeds unless --no-seed (application-dev.yml defaults it OFF so bare
# bootRun / tests do not provision).
if $NO_SEED; then export PHOTON_SEED_ENABLED=false; else export PHOTON_SEED_ENABLED=true; fi

BACKEND_LOG="$LOG_DIR/backend.log"
log "Starting backend (profiles=$SPRING_PROFILES, tenancy ON, seed=$PHOTON_SEED_ENABLED) — log: $BACKEND_LOG"
( cd "$KOTLIN_DIR" && ./gradlew --console=plain bootRun --args="--spring.profiles.active=$SPRING_PROFILES" ) \
  >"$BACKEND_LOG" 2>&1 &
BACKEND_PID=$!

# NOTE: under tenancy ON the app-wide /actuator/health is DOWN (503) by design —
# the @Primary routing DataSource has no tenant bound on the health thread, so the
# `db` indicator fails. That is NOT a failure. Wait on the LIVENESS probe (app
# context started, tenant-DB-independent); readiness/serving is confirmed by the
# resolve probe below.
log "Waiting for backend liveness at http://localhost:$BACKEND_PORT/actuator/health/liveness …"
for i in $(seq 1 120); do
  if curl -fsS "http://localhost:$BACKEND_PORT/actuator/health/liveness" 2>/dev/null | grep -q '"status":"UP"'; then
    log "Backend is UP (liveness)."
    break
  fi
  if ! kill -0 "$BACKEND_PID" 2>/dev/null; then die "Backend exited early — see $BACKEND_LOG"; fi
  sleep 2
  [ "$i" = 120 ] && die "Backend did not become healthy in time — see $BACKEND_LOG"
done

# The seed is a startup ApplicationRunner (photon.seed.enabled=true), so by the time
# health is UP the tenant is provisioned + seeded. Confirm the public resolve for the
# seeded host (fail-soft: log only).
if ! $NO_SEED; then
  log "Verifying anonymous resolve for Host: $PRIMARY_DOMAIN …"
  if curl -fsS -H "Host: $PRIMARY_DOMAIN" \
      "http://localhost:$BACKEND_PORT/api/photon/v1/delivery/pages/resolve?path=/" >/dev/null 2>&1; then
    log "Seed OK — Host: $PRIMARY_DOMAIN resolves the home page."
  else
    warn "Public resolve for $PRIMARY_DOMAIN did not return 200 yet (check $BACKEND_LOG)."
  fi
fi

# =============================================================================
# 4) frontend — Next dev on :3000
# =============================================================================
FRONTEND_PID=""
if ! $NO_FRONTEND && [ -d "$FRONTEND_DIR" ]; then
  # PROD TOPOLOGY: the backend resolves the tenant from the REQUEST HOST. So the Next app's backend base
  # URL is the BOUND public domain (photon.ln), NOT localhost — that way every call (server-to-server SSR
  # resolve AND browser) carries `Host: photon.ln`, and the backend resolves tenant `photon` exactly like
  # prod. (photon.ln resolves to 127.0.0.1 via the /etc/hosts step, so the transport still reaches :8080.)
  # With --proxy the URLs drop the port: api.photon.ln -> :8080 (the seed binds api.photon.ln to the same
  # tenant), and Caddy preserves the Host; the backend's forward-headers-strategy honors it either way.
  local_api_host="$PRIMARY_DOMAIN:$BACKEND_PORT"
  local_site_host="$PRIMARY_DOMAIN:$FRONTEND_PORT"
  if $PROXY; then
    local_api_host="api.$PRIMARY_DOMAIN"; local_site_host="$PRIMARY_DOMAIN"
  elif ! getent hosts "$PRIMARY_DOMAIN" >/dev/null 2>&1; then
    # photon.ln could not be made resolvable (e.g. a sandbox where /etc/hosts is not writable and no
    # --wildcard dnsmasq). The seed ALSO binds `localhost` -> tenant photon (regression #4), and localhost
    # always resolves, so point the frontend at localhost: server-side SSR fetches AND browser calls then
    # carry `Host: localhost`, which the backend resolves to tenant photon exactly like photon.ln. Same
    # single resolve path, no /etc/hosts edit; photon.ln stays the canonical prod-fidelity host when it resolves.
    local_api_host="localhost:$BACKEND_PORT"; local_site_host="localhost:$FRONTEND_PORT"
    warn "photon.ln does not resolve — frontend will reach the backend via localhost:$BACKEND_PORT (bound to tenant photon)."
  fi
  log "Writing $WEB_ENV_FILE"
  cat >"$WEB_ENV_FILE" <<EOF
# Generated by run.sh — Photon v2 dev (prod topology). Do not commit.
HOST=0.0.0.0
PORT=$FRONTEND_PORT
# Backend API base. Two origins on purpose (prod topology, no CORS on the hot path):
#   - Browser: a same-origin RELATIVE "/api" base — every client-side XHR goes to the Next app
#     (:$FRONTEND_PORT) and is proxied server-side by the next.config.ts /api rewrite, so there is
#     no cross-origin request and thus no CORS preflight/headers needed at all.
#   - Server/SSR: the DIRECT backend base ($local_api_host, a host bound to tenant photon) so the
#     Node runtime reaches :$BACKEND_PORT without a proxy hop.
#   - BACKEND_API_ORIGIN: the rewrite target the Next server proxies un-owned /api/* to. Its HOST is
#     bound to tenant photon, and Next also forwards X-Forwarded-Host, so tenant-by-host still resolves.
NEXT_PUBLIC_API_ENDPOINT=/api
API_ENDPOINT=http://$local_api_host/api
BACKEND_API_ORIGIN=http://$local_api_host
# The public site is served at http://$local_site_host (visit it there).
NEXT_PUBLIC_SITE_URL=http://$local_site_host
NEXT_PUBLIC_APP_URL=http://$local_site_host
NEXT_PUBLIC_PHOTON_DEMO_ACCESS=true
EOF

  if command -v pnpm >/dev/null 2>&1; then
    FRONTEND_LOG="$LOG_DIR/frontend.log"
    log "Starting frontend (pnpm --filter web dev) — log: $FRONTEND_LOG"
    ( cd "$FRONTEND_DIR" && pnpm --filter web dev ) >"$FRONTEND_LOG" 2>&1 &
    FRONTEND_PID=$!
  else
    warn "pnpm not found — skipping frontend. Start it with: (cd $FRONTEND_DIR && pnpm --filter web dev)"
  fi
fi

# =============================================================================
# 5) optional reverse proxy (Caddy) on :80
# =============================================================================
CADDY_PID=""
if $PROXY; then
  cat >"$CADDYFILE" <<EOF
# Optional dev reverse proxy — photon.ln -> Next (:$FRONTEND_PORT), api.photon.ln -> backend (:$BACKEND_PORT).
$PRIMARY_DOMAIN, studio.$PRIMARY_DOMAIN {
    reverse_proxy 127.0.0.1:$FRONTEND_PORT
}
api.$PRIMARY_DOMAIN {
    reverse_proxy 127.0.0.1:$BACKEND_PORT
}
EOF
  if command -v caddy >/dev/null 2>&1; then
    log "Starting Caddy reverse proxy on :80 (Caddyfile: $CADDYFILE)."
    caddy run --config "$CADDYFILE" --adapter caddyfile >"$LOG_DIR/caddy.log" 2>&1 &
    CADDY_PID=$!
  else
    warn "--proxy: caddy not found. Install it and run:  caddy run --config $CADDYFILE"
  fi
fi

# =============================================================================
# URLs
# =============================================================================
proxy_note=""; $PROXY && proxy_note=" (or http://$PRIMARY_DOMAIN via --proxy)"
cat <<EOF

$(printf '\033[1;32m')Photon v2 dev is up (prod topology).$(printf '\033[0m')
  Public site   : http://$PRIMARY_DOMAIN:$FRONTEND_PORT$proxy_note
  Studio        : http://studio.$PRIMARY_DOMAIN:$FRONTEND_PORT
  Backend API   : http://localhost:$BACKEND_PORT  (public resolve: /api/photon/v1/delivery/pages/resolve?path=/ , Host: $PRIMARY_DOMAIN)
  Actuator      : http://localhost:$BACKEND_PORT/actuator/health
  MinIO console : http://localhost:$MINIO_CONSOLE_PORT
  Keycloak      : http://localhost:$KEYCLOAK_PORT      (only if started with KEYCLOAK=1)
  Temporal UI   : http://localhost:$TEMPORAL_UI_PORT      (only if started with TEMPORAL=1)

  Seeded tenant : "photon"  domain: $PRIMARY_DOMAIN  (home page at route "/")
  Backend log   : $BACKEND_LOG
EOF

# =============================================================================
# optional E2E runtime checklist (--check): drive every base flow, then tear down
# =============================================================================
if $CHECK; then
  cleanup_check() {
    [ -n "${CADDY_PID:-}" ]    && kill "$CADDY_PID"    2>/dev/null || true
    [ -n "${FRONTEND_PID:-}" ] && kill "$FRONTEND_PID" 2>/dev/null || true
    kill "$BACKEND_PID" 2>/dev/null || true
  }
  # Wait for the Next dev server to answer before the SSR check (backend readiness was
  # already confirmed via the liveness probe above). Skipped when no frontend was started.
  if [ -n "$FRONTEND_PID" ]; then
    log "Waiting for frontend at http://localhost:$FRONTEND_PORT …"
    for i in $(seq 1 90); do
      curl -fsS -o /dev/null "http://localhost:$FRONTEND_PORT/" -H "Host: $PRIMARY_DOMAIN" 2>/dev/null && break
      if ! kill -0 "$FRONTEND_PID" 2>/dev/null; then warn "Frontend exited early — see $FRONTEND_LOG"; break; fi
      sleep 2
      [ "$i" = 90 ] && warn "Frontend did not answer in time — the SSR check may fail (see $FRONTEND_LOG)."
    done
  fi

  log "Running E2E runtime checklist (e2e/runtime-checklist.sh)…"
  CHECK_ENV=(
    "API_BASE=http://localhost:$BACKEND_PORT"
    "SITE_HOST=$PRIMARY_DOMAIN"
    "FRONTEND_BASE=http://localhost:$FRONTEND_PORT"
    "KC_ISSUER=http://localhost:$KEYCLOAK_PORT/realms/photon"
  )
  [ "${KEYCLOAK:-0}" = "1" ] || CHECK_ENV+=("SKIP_KEYCLOAK=1")
  $NO_FRONTEND && CHECK_ENV+=("SKIP_FRONTEND=1")
  env "${CHECK_ENV[@]}" "$ROOT_DIR/e2e/runtime-checklist.sh"
  CHECK_RC=$?
  log "Checklist finished (rc=$CHECK_RC). Tearing down backend/frontend (backing services stay up)."
  cleanup_check
  exit "$CHECK_RC"
fi

# =============================================================================
# optional REAL-BROWSER checklist (--browser-check): drive a headless Chromium
# against the running stack (the guard curl/SSR checks cannot give), then tear down
# =============================================================================
if $BROWSER_CHECK; then
  cleanup_browser_check() {
    [ -n "${CADDY_PID:-}" ]    && kill "$CADDY_PID"    2>/dev/null || true
    [ -n "${FRONTEND_PID:-}" ] && kill "$FRONTEND_PID" 2>/dev/null || true
    kill "$BACKEND_PID" 2>/dev/null || true
  }
  if [ -z "${FRONTEND_PID:-}" ]; then
    warn "--browser-check needs the Next frontend (do not combine with --no-frontend)."
    cleanup_browser_check
    exit 2
  fi

  # Wait for the Next dev server to answer before driving the browser (backend readiness was
  # already confirmed via the liveness probe above).
  log "Waiting for frontend at http://localhost:$FRONTEND_PORT …"
  for i in $(seq 1 90); do
    curl -fsS -o /dev/null "http://localhost:$FRONTEND_PORT/" -H "Host: $PRIMARY_DOMAIN" 2>/dev/null && break
    if ! kill -0 "$FRONTEND_PID" 2>/dev/null; then warn "Frontend exited early — see $FRONTEND_LOG"; break; fi
    sleep 2
    [ "$i" = 90 ] && warn "Frontend did not answer in time — the browser check may fail (see $FRONTEND_LOG)."
  done

  # Playwright is a self-contained devDependency of e2e/; the headless-chromium binary is cached
  # under ~/.cache/ms-playwright. Install the JS package on first run (offline, from the npm cache).
  if [ ! -d "$ROOT_DIR/e2e/node_modules/playwright" ]; then
    log "Installing e2e browser deps (playwright) …"
    ( cd "$ROOT_DIR/e2e" && PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 npm install --no-audit --no-fund ) \
      >"$LOG_DIR/e2e-npm-install.log" 2>&1 \
      || { warn "npm install for e2e/ failed — see $LOG_DIR/e2e-npm-install.log"; cleanup_browser_check; exit 1; }
  fi

  if [ "${KEYCLOAK:-0}" != "1" ]; then
    warn "KEYCLOAK unset — the browser login + studio-write gates (2-3) will be SKIPPED. For full coverage: KEYCLOAK=1 ./run.sh --fresh --browser-check"
  fi

  log "Running REAL-BROWSER checklist (e2e/browser-checklist.mjs)…"
  BROWSER_ENV=(
    "SITE_BASE=http://$local_site_host"
    "STUDIO_BASE=http://$local_site_host/photon-admin"
    "ADMIN_USER=dev-admin@photon.local"
    "ADMIN_PASS=admin"
    "KC=${KEYCLOAK:-0}"
  )
  env "${BROWSER_ENV[@]}" node "$ROOT_DIR/e2e/browser-checklist.mjs"
  BROWSER_RC=$?
  log "Browser checklist finished (rc=$BROWSER_RC). Tearing down backend/frontend (backing services stay up)."
  cleanup_browser_check
  exit "$BROWSER_RC"
fi

# =============================================================================
# wait / detach
# =============================================================================
if $DETACH; then
  log "--detach: leaving processes running. backend PID=$BACKEND_PID${FRONTEND_PID:+ frontend PID=$FRONTEND_PID}${CADDY_PID:+ caddy PID=$CADDY_PID}"
  exit 0
fi

cleanup() {
  log "Shutting down…"
  [ -n "$CADDY_PID" ]    && kill "$CADDY_PID"    2>/dev/null || true
  [ -n "$FRONTEND_PID" ] && kill "$FRONTEND_PID" 2>/dev/null || true
  kill "$BACKEND_PID" 2>/dev/null || true
  log "Backing services are still up — stop them with: docker compose -f $COMPOSE_FILE down"
}
trap cleanup INT TERM
log "Press Ctrl-C to stop the backend/frontend (backing services stay up)."
wait "$BACKEND_PID"
