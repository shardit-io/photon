# Running Photon v2 locally — in PROD topology

`./run.sh` brings up the local stack so **dev shows exactly what prod will show**: the app is a
DB-per-tenant multitenant system, and both dev and prod resolve the tenant from the request **HOST**
(the public perimeter) / OIDC claim (admin). Dev does the SAME — tenancy is ON, one real tenant is
provisioned, and host-based resolution is live. There is **no dev-only code path**: dev runs the same
code as prod; only configuration differs (tenancy on, seed on, dev DB creds, the pre-existing
permissive dev HTTP security).

```
./run.sh                 # full stack: DNS + services + backend + seed + frontend
./run.sh --fresh         # wipe DB volumes first (Flyway re-migrates, tenant re-seeded)
./run.sh --no-frontend   # backend + seed only
./run.sh --no-seed       # do not provision/seed the tenant
./run.sh --detach        # start in background and return
./run.sh --wildcard      # use dnsmasq for *.photon.ln instead of /etc/hosts
./run.sh --proxy         # also run a Caddy reverse proxy on :80 (drops the port from URLs)
KEYCLOAK=1 TEMPORAL=1 ./run.sh   # also start the optional keycloak / temporal services
```

## How it mirrors prod

There are **two host levels**, both real prod pieces, both registered by the seed:

1. **host → TENANT** (the tenancy perimeter). The control-plane `tenant_domain` map binds
   `photon.ln → tenant "photon"`. On a request, `HostTenantResolver` looks the request Host up in
   that map and binds the `TenantContext`, so the routing DataSource picks the tenant's database.
   **Fail-closed**: a host that was never bound resolves to no tenant (no subdomain heuristic, no
   silent default) — exactly like prod.
2. **host → SITE** (inside the tenant). public-delivery's own `delivery_host_binding` binds
   `photon.ln → the "default" site`, so the serve runtime resolves which site's current release to
   serve.

The write side is prod-real too: every command runs through the `CommandGateway` under the
deny-by-default **`HostAuthorizationPolicy`** (permits a SERVICE/system actor and a matching-tenant
admin/editor; denies everything else). The seed runs as a **SERVICE actor** (a service-account JWT on
the security context), so the same policy that would run in prod permits the system writes — no policy
weakening, no auth bypass. The SERVICE actor is **hardened**: the identity mapper mints
`ActorKind.SERVICE` only for a genuine client-credentials token whose `preferred_username` is tied to
its `azp` (`service-account-<clientId>`), so an interactive user cannot escalate to SERVICE merely by
choosing a `service-account-*` username.

The seed binds not just `photon.ln` but also the `api.` and `studio.` subdomains (both the
control-plane host→tenant edge and the delivery host→site edge) to the same tenant/site, so every host
the launcher advertises resolves instead of failing closed.

## DNS options — making `photon.ln` resolve to 127.0.0.1

Host-based resolution needs `photon.ln` (and a couple of subdomains) to point at your machine. Pick one:

| Option | How | When |
|---|---|---|
| **/etc/hosts** (default) | `run.sh` adds `127.0.0.1 photon.ln studio.photon.ln api.photon.ln` (idempotent, needs sudo; prints the block to paste if it can't) | simplest; fixed set of hostnames |
| **dnsmasq wildcard** (`--wildcard`) | writes `address=/photon.ln/127.0.0.1` to `/etc/dnsmasq.d/photon.conf` and restarts dnsmasq | you want `*.photon.ln` (any subdomain) |
| **Caddy proxy** (`--proxy`) | a reverse proxy on `:80` maps `photon.ln → :3000` and `api.photon.ln → :8080` | you want URLs without a `:port` |

Always visit the site **through the domain** (`http://photon.ln:3000`), not `localhost`. How the
tenant Host reaches the backend: `run.sh` writes the Next app's backend base URL as the **bound public
domain** (`http://photon.ln:8080/api`, or `http://api.photon.ln/api` under `--proxy`), not `localhost`.
Because the base URL's host IS the bound domain, every backend call — the server-side SSR resolve and
the browser call alike — carries `Host: photon.ln` (or `api.photon.ln`), and the backend resolves the
tenant from it (the port is stripped before lookup). The backend also sets
`server.forward-headers-strategy=framework`, so when it sits behind a proxy that terminates the public
host (the `--proxy` Caddy, or a prod gateway) it honors `X-Forwarded-Host`. Pointing the backend base
at `localhost` would resolve to no tenant (fail-closed).

## What the single-tenant seed contains

The seed runs on backend startup (`photon.seed.enabled=true`, idempotent) through the **real write
path** — domain services + `CommandGateway` + the real provisioning steps, never raw SQL:

- **provision** tenant `photon` with domain `photon.ln`: create its physical database, run the
  per-tenant Flyway baseline + every module's tenant migration line, register it ACTIVE in the
  control-plane with its datasource attached, and bind `photon.ln` (plus `api.photon.ln` and
  `studio.photon.ln`) → `photon` in the control-plane;
- **inside the tenant**: a site Profile with its default `main` branch; the delivery
  `photon.ln → default site` binding; a **home page** at route `/` built from real base-kit blocks
  (`base-kit::hero-spotlight` + `base-kit::rich-text`); a published **release** whose publish drives
  the inline compile-on-publish seam (Temporal OFF), freezing the immutable delivery artifact and
  swapping the current-release pointer.

Net effect: an anonymous `GET` for `Host: photon.ln` serves the seeded home page.

## Base features to click

- **Public site**: `http://photon.ln:3000` — the seeded home page (hero + rich-text), served from the
  frozen delivery artifact.
- **Public resolve API** (raw): `curl -H 'Host: photon.ln' 'http://localhost:8080/api/photon/v1/delivery/pages/resolve?path=/'`
- **Sitemap / robots**: `http://localhost:8080/api/photon/v1/delivery/sitemap.xml` (Host: photon.ln).
- **Actuator health**: `http://localhost:8080/actuator/health`.
- **MinIO console**: `http://localhost:9001` (object storage for media blobs).

## Ports

| Service | URL |
|---|---|
| Public site (Next) | http://photon.ln:3000 |
| Studio (Next) | http://studio.photon.ln:3000 |
| Backend (API + actuator) | http://localhost:8080 |
| Keycloak (`KEYCLOAK=1`) | http://localhost:8081 |
| MinIO console | http://localhost:9001 |
| Temporal UI (`TEMPORAL=1`) | http://localhost:8233 |

## Known follow-up

The **public seeded site works now** (anonymous host-based serve). Remaining items:

- **Runtime studio editing** needs a Keycloak user whose token carries a `tenant` claim equal to the
  bound tenant AND an admin/editor realm role — that is what the `HostAuthorizationPolicy` requires for
  a USER (not SERVICE) write. Wiring the dev Keycloak realm with such a user/role (and reconciling
  `HostAuthorizationPolicy.DEFAULT_ADMIN_ROLES` with the realm's role names) is the remaining step to
  edit through the studio; the seed itself uses the SERVICE-actor path and does not depend on it. The
  seeded home page is a published `content.document` served from the compiled artifact; it is not yet
  committed as a `PageRef` into the profile's `main` branch tree, so it will not appear in a studio
  branch view until that commit is added alongside the studio user.
- **True per-Host multi-tenant fidelity through the Next frontend** (multiple tenants, each visited by
  its own Host): today the launcher pins the Next backend base to one bound domain, which is correct for
  the single seeded tenant. Serving N tenants each by its own browser Host through one Next instance
  additionally requires the Next SSR layer to forward the incoming request Host as `X-Forwarded-Host` on
  its server-to-server backend calls (the backend already honors it via `forward-headers-strategy`).
- **Operational clarity (optional)**: the dev app/control database and the seeded tenant database can be
  given distinct names so the control-plane tables and tenant tables never share one physical database.
